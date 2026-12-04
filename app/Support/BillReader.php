<?php

namespace App\Support;

use App\Models\BillUpload;
use App\Models\Ledger;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Reads a bill photo uploaded at the gate with OpenAI and fills in what accounts needs: which side it is
 * (to pay / to receive), the party and its account, bill number, date and amount. Accounts still checks
 * every bill before it goes into the books; this only saves the typing.
 */
class BillReader
{
    /** Formats OpenAI accepts as images. Others (e.g. HEIC) are converted with GD when possible. */
    protected const SENDABLE = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    /** Longest side sent to OpenAI: enough for small print, without paying for a 12-megapixel photo. */
    protected const MAX_SIDE = 2000;

    public static function enabled(): bool
    {
        return OpenAi::enabled();
    }

    /** Reads the bill after the response is sent, so the gateman isn't kept waiting. */
    public static function queue(BillUpload $upload): void
    {
        if (! static::enabled()) {
            $upload->forceFill(['ai_status' => 'off'])->save();

            return;
        }

        $upload->forceFill(['ai_status' => 'reading', 'ai_error' => null])->save();
        $id = $upload->id;
        dispatch(function () use ($id) {
            if ($upload = BillUpload::find($id)) {
                BillReader::read($upload);
            }
        })->afterResponse();
    }

    /** Reads the photo now and saves what was found. Returns false (with ai_error set) when it couldn't. */
    public static function read(BillUpload $upload): bool
    {
        @set_time_limit(180);

        try {
            [$bytes, $mime] = static::image($upload);
            $data = OpenAi::readImage($bytes, $mime, static::prompt());
        } catch (Throwable $e) {
            Log::warning('Bill photo #'.$upload->id.' could not be read: '.$e->getMessage());
            $upload->forceFill(['ai_status' => 'failed', 'ai_error' => mb_substr($e->getMessage(), 0, 500), 'ai_read_at' => now()])->save();

            return false;
        }

        static::apply($upload, static::clean($data));

        return true;
    }

    /** The photo as bytes OpenAI accepts, shrunk to MAX_SIDE when GD can open it. */
    protected static function image(BillUpload $upload): array
    {
        $disk = Storage::disk('local');
        if (! $disk->exists($upload->file_path)) {
            throw new \RuntimeException('The photo file is missing.');
        }
        $bytes = $disk->get($upload->file_path);
        $mime = (string) $upload->mime;

        $img = function_exists('imagecreatefromstring') ? @imagecreatefromstring($bytes) : false;
        if ($img === false) {
            if (! in_array($mime, self::SENDABLE, true)) {
                throw new \RuntimeException('This photo format ('.($mime ?: 'unknown').') cannot be read. Set the phone camera to save photos as JPEG ("Most Compatible").');
            }

            return [$bytes, $mime];
        }

        $img = static::upright($img, $bytes);
        [$w, $h] = [imagesx($img), imagesy($img)];
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        if ($scale < 1) {
            $img = imagescale($img, (int) round($w * $scale), (int) round($h * $scale));
        }

        ob_start();
        imagejpeg($img, null, 85);

        return [ob_get_clean(), 'image/jpeg'];
    }

    /** Phone photos are often stored sideways with an EXIF note saying so; turn them the right way up. */
    protected static function upright(\GdImage $img, string $bytes): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $img;
        }
        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
        $angle = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return $angle ? imagerotate($img, $angle, 0) : $img;
    }

    protected static function prompt(): string
    {
        $us = trim(config('company.name').(config('company.gstin') ? ' (GSTIN '.config('company.gstin').')' : ''));

        return <<<TXT
        This is a photo of a bill / tax invoice received at the gate of our factory. We are "$us".
        Read it and reply with this JSON object (use null for anything not printed or not clearly readable):
        {
          "is_bill": true if this is a bill, tax invoice or cash memo; false for anything else (challan only, letter, blank, unreadable),
          "document_type": e.g. "Tax Invoice", "Bill of Supply", "Delivery Challan", "Cash Memo",
          "seller_name": the company that issued the bill,
          "seller_gstin": seller's 15-character GSTIN,
          "buyer_name": the company billed (Bill To / Buyer),
          "buyer_gstin": buyer's 15-character GSTIN,
          "seller_is_us": true if the seller is us ("$us"), false if the buyer is us, null if unclear,
          "bill_number": the invoice / bill number exactly as printed,
          "bill_date": the invoice date as YYYY-MM-DD,
          "taxable_amount": total before tax, as a number,
          "cgst": number, "sgst": number, "igst": number,
          "total_amount": the final grand total payable, as a number,
          "items": [ {"description": string, "quantity": number, "unit": string, "rate": number, "amount": number} ] (at most 15 lines),
          "vehicle_number": vehicle / lorry number if printed,
          "confidence": "high", "medium" or "low" — how sure you are of the totals and bill number,
          "remarks": one short sentence about anything unclear, cut off or handwritten, else null
        }
        Numbers must be plain numbers without currency symbols or commas.
        TXT;
    }

    /** Trims strings, turns amounts into numbers and drops anything malformed. */
    protected static function clean(array $d): array
    {
        $str = fn ($v, $max = 255) => is_scalar($v) && trim((string) $v) !== '' ? mb_substr(trim((string) $v), 0, $max) : null;
        $num = function ($v) {
            if (is_string($v)) {
                $v = preg_replace('/[^0-9.\-]/', '', $v);
            }

            return is_numeric($v) ? round((float) $v, 2) : null;
        };
        $gstin = fn ($v) => ($v = strtoupper((string) preg_replace('/\s+/', '', (string) $v))) && preg_match('/^[0-9]{2}[A-Z0-9]{13}$/', $v) ? $v : null;
        $date = function ($v) {
            if (! is_string($v) || trim($v) === '') {
                return null;
            }
            try {
                // Indian bills write dates day first: 04/12/2026 is 4 December, not 12 April.
                if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{2}|\d{4})$#', trim($v), $m)) {
                    $year = strlen($m[3]) === 2 ? 2000 + (int) $m[3] : (int) $m[3];

                    return checkdate((int) $m[2], (int) $m[1], $year) ? sprintf('%04d-%02d-%02d', $year, $m[2], $m[1]) : null;
                }
                $date = \Carbon\Carbon::parse($v);

                // A misread year (e.g. 2062) is worse than no date.
                return $date->year >= 2000 && $date->lte(now()->addMonths(2)) ? $date->toDateString() : null;
            } catch (Throwable) {
                return null;
            }
        };

        return [
            'is_bill' => ($d['is_bill'] ?? true) !== false,
            'document_type' => $str($d['document_type'] ?? null, 60),
            'seller_name' => $str($d['seller_name'] ?? null),
            'seller_gstin' => $gstin($d['seller_gstin'] ?? null),
            'buyer_name' => $str($d['buyer_name'] ?? null),
            'buyer_gstin' => $gstin($d['buyer_gstin'] ?? null),
            'seller_is_us' => is_bool($d['seller_is_us'] ?? null) ? $d['seller_is_us'] : null,
            'bill_number' => $str($d['bill_number'] ?? null, 60),
            'bill_date' => $date($d['bill_date'] ?? null),
            'taxable_amount' => $num($d['taxable_amount'] ?? null),
            'cgst' => $num($d['cgst'] ?? null),
            'sgst' => $num($d['sgst'] ?? null),
            'igst' => $num($d['igst'] ?? null),
            'total_amount' => $num($d['total_amount'] ?? null),
            'items' => collect(is_array($d['items'] ?? null) ? $d['items'] : [])->take(15)->filter(fn ($i) => is_array($i))->map(fn ($i) => [
                'description' => $str($i['description'] ?? null),
                'quantity' => $num($i['quantity'] ?? null),
                'unit' => $str($i['unit'] ?? null, 20),
                'rate' => $num($i['rate'] ?? null),
                'amount' => $num($i['amount'] ?? null),
            ])->values()->all(),
            'vehicle_number' => $str($d['vehicle_number'] ?? null, 30),
            'confidence' => in_array($d['confidence'] ?? null, ['high', 'medium', 'low'], true) ? $d['confidence'] : null,
            'remarks' => $str($d['remarks'] ?? null, 300),
        ];
    }

    /** Fills the upload from what was read. Fields accounts has already set are left alone. */
    protected static function apply(BillUpload $upload, array $d): void
    {
        $direction = static::direction($d) ?? $upload->direction;
        [$partyName, $partyGstin] = $direction === 'receivable'
            ? [$d['buyer_name'], $d['buyer_gstin']]
            : [$d['seller_name'], $d['seller_gstin']];

        $untouched = ! $upload->reviewed_at; // nobody in accounts has saved it yet
        if ($untouched) {
            $upload->direction = $direction;
        }
        $upload->party_name ??= $partyName;
        $upload->bill_number ??= $d['bill_number'];
        $upload->bill_date ??= $d['bill_date'];
        $upload->amount ??= ($d['total_amount'] > 0 ? $d['total_amount'] : null);
        if ($untouched || ! $upload->ledger_id) {
            $upload->ledger_id = static::matchLedger($upload->direction, $partyName, $partyGstin)?->id ?? $upload->ledger_id;
        }

        $upload->ai_status = 'done';
        $upload->ai_data = $d;
        $upload->ai_error = $d['is_bill'] ? null : 'This photo does not look like a bill'.($d['document_type'] ? ' ('.$d['document_type'].')' : '').'.';
        $upload->ai_read_at = now();
        $upload->save();
    }

    /** To pay or to receive: by our GSTIN first, then by what the model said. */
    protected static function direction(array $d): ?string
    {
        $ours = strtoupper((string) config('company.gstin'));
        if ($ours !== '') {
            if ($d['seller_gstin'] === $ours) {
                return 'receivable';
            }
            if ($d['buyer_gstin'] === $ours) {
                return 'payable';
            }
        }

        return match ($d['seller_is_us']) {
            true => 'receivable',
            false => 'payable',
            default => null,
        };
    }

    /** The supplier (to pay) or customer (to receive) account: same GSTIN, else the same name. */
    public static function matchLedger(string $direction, ?string $name, ?string $gstin): ?Ledger
    {
        $parties = Ledger::where('ledger_group', $direction === 'payable' ? 'creditors' : 'debtors')->where('status', 'active');

        if ($gstin && ($ledger = (clone $parties)->where('gstin', $gstin)->first())) {
            return $ledger;
        }
        if (! $name || ! ($key = static::nameKey($name))) {
            return null;
        }

        return (clone $parties)->get(['id', 'name'])->first(fn ($l) => static::nameKey($l->name) === $key);
    }

    /** "M/s. Shree Polymers Pvt. Ltd." and "SHREE POLYMERS PRIVATE LIMITED" both become "shreepolymers". */
    protected static function nameKey(string $name): string
    {
        $n = strtolower($name);
        $n = preg_replace('/\b(m\/s|messrs|the|pvt|private|ltd|limited|llp|co|company|and|&|inc|corp|corporation)\b\.?/', ' ', $n);

        return preg_replace('/[^a-z0-9]/', '', $n);
    }
}
