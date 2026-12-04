<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\Rule;

/**
 * How a POS bill's goods leave the factory, and its gate pass. The gate checks the pass (scanning its QR code)
 * and records the exit; a pass lets goods out once only.
 */
class Dispatch extends Model
{
    public const CODE_PREFIX = 'GP';

    public const MODES = [
        'customer_vehicle' => "Customer's vehicle (pickup)",
        'own_vehicle' => 'Our vehicle',
        'transporter' => 'Transporter',
        'courier' => 'Courier / parcel',
        'hand' => 'By hand (no vehicle)',
    ];

    /** Modes in which a vehicle carries the goods out, so its number is needed at the gate. */
    public const VEHICLE_MODES = ['customer_vehicle', 'own_vehicle', 'transporter'];

    public const STATUSES = [
        'ready' => 'Waiting to exit',
        'exited' => 'Exited',
        'cancelled' => 'Cancelled',
    ];

    /** Above this bill value (₹) an e-way bill is normally needed to move goods. */
    public const EWAY_LIMIT = 50000;

    protected $fillable = ['mode', 'vehicle_number', 'driver_name', 'driver_phone', 'transporter_name', 'lr_number', 'eway_bill_number', 'packages', 'ship_to', 'note'];

    protected function casts(): array
    {
        return [
            'exited_at' => 'datetime',
            'packages' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Dispatch $d) {
            $d->code ??= static::nextCode();
        });
    }

    public static function nextCode(): string
    {
        $last = static::where('code', 'like', self::CODE_PREFIX.'-%')->orderByDesc('id')->value('code');
        $number = $last && preg_match('/(\d+)$/', $last, $m) ? (int) $m[1] + 1 : 1;
        do {
            $code = self::CODE_PREFIX.'-'.str_pad((string) $number++, 4, '0', STR_PAD_LEFT);
        } while (static::where('code', $code)->exists());

        return $code;
    }

    /**
     * Validation for the dispatch fields, under $prefix (e.g. "dispatch." inside the POS form).
     * $when is the condition under which they are asked for at all.
     */
    public static function rules(string $prefix = '', bool $when = true): array
    {
        $req = fn (array $rules) => $when ? $rules : ['nullable'];
        $needsVehicle = Rule::requiredIf(fn () => $when && in_array(request()->input($prefix.'mode'), self::VEHICLE_MODES, true));
        $needsTransporter = Rule::requiredIf(fn () => $when && request()->input($prefix.'mode') === 'transporter');

        return [
            $prefix.'mode' => $req(['required', Rule::in(array_keys(self::MODES))]),
            $prefix.'vehicle_number' => [$needsVehicle, 'nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9\s\-]{4,20}$/'],
            $prefix.'driver_name' => ['nullable', 'string', 'max:100'],
            $prefix.'driver_phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]{7,20}$/'],
            $prefix.'transporter_name' => [$needsTransporter, 'nullable', 'string', 'max:150'],
            $prefix.'lr_number' => ['nullable', 'string', 'max:60'],
            $prefix.'eway_bill_number' => ['nullable', 'string', 'max:20', 'regex:/^[0-9\s]{12,14}$/'],
            $prefix.'packages' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            $prefix.'ship_to' => ['nullable', 'string', 'max:1000'],
            $prefix.'note' => ['nullable', 'string', 'max:300'],
        ];
    }

    public static function messages(string $prefix = ''): array
    {
        return [
            $prefix.'mode.required' => 'Say how the goods leave (customer pickup, our vehicle, transporter…).',
            $prefix.'vehicle_number.required' => 'Enter the vehicle number for the gate pass.',
            $prefix.'vehicle_number.regex' => 'Enter a vehicle number like MH12AB1234.',
            $prefix.'transporter_name.required' => "Enter the transporter's name.",
            $prefix.'driver_phone.regex' => "Enter a valid mobile number for the driver.",
            $prefix.'eway_bill_number.regex' => 'An e-way bill number has 12 digits.',
        ];
    }

    /** Fills from validated input, tidying the numbers the gate compares. */
    public function fillDetails(array $data): static
    {
        $this->fill(collect($data)->only($this->fillable)->all());
        $this->vehicle_number = static::plate($this->vehicle_number);
        $this->eway_bill_number = $this->eway_bill_number ? preg_replace('/\s+/', '', $this->eway_bill_number) : null;
        if (! in_array($this->mode, self::VEHICLE_MODES, true) && ! $this->vehicle_number) {
            $this->vehicle_number = null;
        }

        return $this;
    }

    /** "mh 12-ab 1234" → "MH12AB1234", so a typed or scanned number matches. */
    public static function plate(?string $value): ?string
    {
        $plate = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $value));

        return $plate !== '' ? $plate : null;
    }

    /** Cartons / bags for a bill's lines, from each product's pieces per pack. Null when no product says. */
    public static function packagesFor(iterable $items): ?int
    {
        $packs = 0;
        foreach ($items as $item) {
            $product = $item instanceof VoucherItem ? $item->product : ($item['product'] ?? null);
            $qty = (float) ($item instanceof VoucherItem ? $item->quantity : ($item['quantity'] ?? 0));
            if ($product && (int) $product->pieces_per_pack > 0 && $qty > 0) {
                $packs += (int) ceil($qty / (int) $product->pieces_per_pack);
            }
        }

        return $packs ?: null;
    }

    public function scopeWaiting(Builder $query): void
    {
        $query->where('status', 'ready');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function exitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'exited_by');
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    public function modeLabel(): string
    {
        return self::MODES[$this->mode] ?? (string) $this->mode;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? (string) $this->status;
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            'ready' => 'bg-amber-100 text-amber-800',
            'exited' => 'bg-emerald-100 text-emerald-800',
            default => 'bg-red-100 text-red-700',
        };
    }

    public function needsVehicle(): bool
    {
        return in_array($this->mode, self::VEHICLE_MODES, true);
    }

    /** "MH12AB1234" → "MH 12 AB 1234" for reading at a glance. */
    public function plateDisplay(): ?string
    {
        if (! $this->vehicle_number) {
            return null;
        }

        return preg_match('/^([A-Z]{2})(\d{1,2})([A-Z]{0,3})(\d{1,4})$/', $this->vehicle_number, $m)
            ? implode(' ', array_filter([$m[1], $m[2], $m[3], $m[4]], fn ($part) => $part !== ''))
            : $this->vehicle_number;
    }
}
