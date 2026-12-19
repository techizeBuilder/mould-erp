<?php

namespace App\Support;

use App\Models\Ledger;
use App\Models\SalesOrder;
use App\Models\TradeDocument;
use App\Models\Voucher;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Turns a tax invoice, sales order, credit / debit note, purchase order or delivery note into the data that
 * print.document lays out. All six share the company's printed format and differ in boxes, columns and footer.
 */
class DocumentPrint
{
    /** Units as printed, and the decimals their quantities show. */
    protected const UNITS = [
        'pcs' => ['PCS', 3], 'kg' => ['KG', 3], 'nos' => ['nos', 0], 'pack' => ['PKT', 0], 'carton' => ['CTN', 0], 'set' => ['SET', 0], 'box' => ['BOX', 0],
    ];

    public static function invoice(Voucher $bill): array
    {
        $bill->loadMissing(['items.product:id,pieces_per_pack', 'mainLedger.customer', 'dispatch', 'salesOrder']);
        $pass = $bill->dispatch?->status === 'cancelled' ? null : $bill->dispatch;
        $details = ($bill->print_details ?? []) + self::invoiceDefaults($bill);
        $rate = (float) $bill->gst_rate;

        $items = $bill->items->map(fn ($i) => self::row($i, $rate, $i->detail ?: self::packing($i)));
        $number = $bill->reference ?: $bill->code;
        $buyer = self::ledgerParty($bill->mainLedger);
        $consignee = self::consignee($details, $buyer);
        if ($pass?->ship_to && empty($details['consignee_address'])) {
            $consignee['address'] = $pass->ship_to;
        }

        return self::base('invoice', 'Tax Invoice', $details) + self::amounts($items, $bill->is_interstate, 'Output', (float) $bill->round_off) + [
            'number' => $number,
            'date' => $bill->voucher_date,
            'layout' => 'invoice',
            'parties' => [['Consignee (Ship to)', $consignee], ['Buyer (Bill to)', $buyer]],
            'cells' => [
                [['Invoice No.', $number, 'e-Way Bill No.', $details['eway_bill_no'] ?? null], ['Dated', self::date($bill->voucher_date)]],
                [['Delivery Note', $details['delivery_note'] ?? null], ['Mode/Terms of Payment', $details['payment_terms'] ?? null]],
                [['Reference No. & Date.', $details['reference'] ?? null], ['Other References', $details['other_references'] ?? null]],
                [["Buyer's Order No.", $details['buyer_order_no'] ?? null], ['Dated', self::date($details['buyer_order_date'] ?? null)]],
                [['Dispatch Doc No.', $details['dispatch_doc_no'] ?? null], ['Delivery Note Date', self::date($details['delivery_note_date'] ?? null)]],
                [['Dispatched through', $details['dispatched_through'] ?? null], ['Destination', $details['destination'] ?? null]],
                [['Bill of Lading/LR-RR No.', $details['lr_number'] ?? null], ['Motor Vehicle No.', $details['vehicle_number'] ?? null]],
            ],
            'columns' => ['hsn', 'qty', 'rate_incl', 'rate', 'per'],
            'hsn_summary' => true,
            'show_total_qty' => false,
            'bank' => true,
            'declaration' => config('company.invoice_declaration'),
            'terms' => config('company.invoice_terms'),
            'sign' => 'invoice',
            'footer' => 'This is a Computer Generated Invoice',
            'copies' => ['ORIGINAL FOR RECIPIENT', 'DUPLICATE FOR TRANSPORTER', 'TRIPLICATE FOR SUPPLIER'],
            'eway' => empty($details['eway_bill_no']) ? null : ['details' => $details, 'from' => self::company(), 'to' => $buyer, 'ship_to' => $consignee],
        ];
    }

    /** What the bill's order and gate pass already say; anything entered by hand takes their place. */
    public static function invoiceDefaults(Voucher $bill): array
    {
        $pass = $bill->dispatch?->status === 'cancelled' ? null : $bill->dispatch;

        return array_filter([
            'buyer_order_no' => $bill->salesOrder?->po_number,
            'buyer_order_date' => $bill->salesOrder?->po_date?->format('Y-m-d'),
            'payment_terms' => BuyerScore::label('payment_terms', $bill->salesOrder?->payment_terms),
            'eway_bill_no' => $pass?->eway_bill_number,
            'vehicle_number' => $pass?->vehicle_number,
            'lr_number' => $pass?->lr_number,
            'transporter_name' => $pass?->transporter_name,
            'dispatched_through' => $pass ? ($pass->transporter_name ?: ($pass->needsVehicle() ? 'BY ROAD' : $pass->modeLabel())) : null,
        ]);
    }

    public static function salesOrder(SalesOrder $order): array
    {
        $order->loadMissing(['items.product:id,hsn_code', 'customer.ledger']);
        $details = ($order->print_details ?? []) + self::salesOrderDefaults($order);
        $rate = (float) $order->gst_percent;
        $due = $order->required_by ?? $order->order_date;

        $items = $order->items->map(fn ($i) => ['hsn' => $i->product?->hsn_code, 'due' => self::date($due)] + self::row($i, $rate, $i->detail));
        $extras = array_filter([
            'Less : Discount' => -(float) $order->discount_amount,
            'Mould Charges' => (float) $order->mould_total,
            'Freight' => (float) $order->freight_amount,
        ]);
        $c = $order->customer;
        $buyer = self::party($c->company_name, $c->address ?: collect([$c->city, $c->state])->filter()->join(', '), $c->gstin, $c->state);
        $consignee = self::consignee($details, $buyer);
        if (empty($details['consignee_address']) && $order->shipping_address) {
            $consignee['address'] = $order->shipping_address;
        }

        return self::base('sales_order', 'SALES ORDER', $details) + self::amounts($items, self::interstate($c->gstin, $c->state), 'Output', 0, $extras) + [
            'number' => $order->code,
            'date' => $order->order_date,
            'layout' => 'order',
            'parties' => [['Consignee (Ship to)', $consignee], ['Buyer (Bill to)', $buyer]],
            'cells' => [
                [['Voucher No.', $order->code], ['Dated', self::date($order->order_date)]],
                [['', null], ['Mode/Terms of Payment', $details['payment_terms'] ?? null]],
                [["Buyer's Ref./Order No.", $details['buyer_ref'] ?? null], ['Other References', $details['other_references'] ?? null]],
                [['Dispatched through', $details['dispatched_through'] ?? null], ['Destination', $details['destination'] ?? null]],
            ],
            'columns' => ['hsn', 'due', 'qty', 'rate', 'per'],
            'hsn_summary' => false,
            'show_total_qty' => true,
            'bank' => true,
            'declaration' => config('company.order_declaration'),
        ];
    }

    public static function salesOrderDefaults(SalesOrder $order): array
    {
        return array_filter([
            'buyer_ref' => $order->po_number,
            'payment_terms' => BuyerScore::label('payment_terms', $order->payment_terms),
        ]);
    }

    public static function document(TradeDocument $doc): array
    {
        $doc->loadMissing('items');
        $details = $doc->details ?? [];
        $items = $doc->items->map(fn ($i) => ['due' => self::date($i->due_on)] + self::row($i, (float) $i->gst_rate, $i->detail));
        $party = $doc->party;
        $get = fn (string $key) => $details[$key] ?? null;
        $two = fn (string $left, ?string $leftValue, string $right, ?string $rightValue) => [[$left, $leftValue], [$right, $rightValue]];

        $first = [['Voucher No.', $doc->number], ['Dated', self::date($doc->doc_date)]];
        $mode = $two('', null, 'Mode/Terms of Payment', $get('payment_terms'));
        $order = $two("Buyer's Order No.", $get('buyer_order_no'), 'Dated', self::date($get('buyer_order_date')));
        $dispatchDoc = $two('Dispatch Doc No.', $get('dispatch_doc_no'), '', null);
        $through = $two('Dispatched through', $get('dispatched_through'), 'Destination', $get('destination'));
        $billTo = [['Consignee (Ship to)', self::consignee($details, $party)], ['Buyer (Bill to)', $party]];

        $layout = match ($doc->type) {
            'credit_note' => [
                'layout' => 'invoice',
                'parties' => $billTo,
                'cells' => [$two('Credit Note No.', $doc->number, 'Dated', self::date($doc->doc_date)), $mode,
                    $two('Original Invoice No. & Date.', $get('original_invoice'), 'Other References', $get('other_references')), $order, $dispatchDoc, $through],
                'columns' => ['hsn', 'qty', 'rate', 'per'],
                'hsn_summary' => true,
                'show_total_qty' => false,
                'bank' => true,
            ],
            'debit_note' => [
                'layout' => 'order',
                'parties' => $billTo,
                'cells' => [$two('Debit Note No.', $doc->number, 'Dated', self::date($doc->doc_date)),
                    $two('Original Invoice No. & Date.', $get('original_invoice'), 'Other References', $get('other_references')),
                    $two('Bill of Lading/LR-RR No.', $get('lr_number'), 'Motor Vehicle No.', $get('vehicle_number'))],
                'terms_label' => '',
                'columns' => ['qty', 'rate', 'per'],
                'hsn_summary' => false,
                'show_total_qty' => true,
                'bank' => true,
            ],
            'purchase_order' => [
                'layout' => 'order',
                'company_label' => 'Invoice To',
                'parties' => [['Consignee (Ship to)', self::company() + ['own' => true]], ['Supplier (Bill from)', $party]],
                'cells' => [$first, $mode, $two('Reference No. & Date.', $get('reference') ?? $doc->number, 'Other References', $get('other_references')), $through],
                'columns' => ['due', 'qty', 'rate', 'per'],
                'hsn_summary' => false,
                'show_total_qty' => true,
                'bank' => false,
            ],
            'delivery_note' => [
                'layout' => 'order',
                'parties' => $billTo,
                'cells' => [$two('Delivery Note No.', $doc->number, 'Dated', self::date($doc->doc_date)), $mode,
                    $two('Reference No. & Date.', $get('reference'), 'Other References', $get('other_references')), $order, $dispatchDoc, $through],
                'columns' => ['hsn', 'qty', 'rate', 'per'],
                'hsn_summary' => true,
                'show_total_qty' => true,
                'bank' => false,
                'sign' => 'received',
            ],
        };

        return $layout + self::base($doc->type, $doc->title, $details)
            + self::amounts($items, $doc->is_interstate, $doc->type === 'purchase_order' ? 'Input' : 'Output', (float) $doc->round_off)
            + ['number' => $doc->number, 'date' => $doc->doc_date];
    }

    /** What most documents share; a key given by the document itself is used instead. */
    protected static function base(string $kind, string $title, array $details): array
    {
        return [
            'kind' => $kind,
            'title' => $title,
            'company' => self::company(),
            'company_label' => null,
            'einvoice' => empty($details['irn']) ? null : [
                'irn' => $details['irn'], 'ack_no' => $details['ack_no'] ?? null, 'ack_date' => self::date($details['ack_date'] ?? null), 'qr' => $details['einvoice_qr'] ?? null,
            ],
            'terms_of_delivery' => $details['terms_of_delivery'] ?? null,
        ] + (in_array($kind, ['invoice'], true) ? [] : ['sign' => $kind === 'delivery_note' ? 'received' : 'simple', 'footer' => 'This is a Computer Generated Document', 'copies' => [null], 'eway' => null, 'terms' => null])
          + ($kind === 'debit_note' ? [] : ['terms_label' => 'Terms of Delivery'])
          + (in_array($kind, ['invoice', 'sales_order'], true) ? [] : ['declaration' => null]);
    }

    public static function company(): array
    {
        $c = config('company');

        return [
            'name' => ($c['legal_name'] ?? null) ?: $c['name'], 'address' => $c['address'], 'msme' => $c['msme'] ?? null, 'phone' => $c['phone'],
            'gstin' => $c['gstin'], 'state' => $c['state'], 'state_line' => GstState::line($c['gstin'], $c['state']), 'email' => $c['email'],
            'pan' => $c['pan'] ?: (strlen((string) $c['gstin']) === 15 ? substr($c['gstin'], 2, 10) : null),
        ];
    }

    public static function party(string $name, ?string $address, ?string $gstin, ?string $state): array
    {
        return ['name' => $name, 'address' => $address, 'gstin' => $gstin, 'state' => $state, 'state_line' => GstState::line($gstin, $state)];
    }

    public static function ledgerParty(Ledger $ledger): array
    {
        $address = $ledger->address ?: $ledger->customer?->city;

        return self::party($ledger->customer?->company_name ?? $ledger->name, $address, $ledger->gstin, $ledger->state);
    }

    protected static function consignee(array $details, array $buyer): array
    {
        if (empty($details['consignee_name']) && empty($details['consignee_address'])) {
            return $buyer;
        }

        return self::party($details['consignee_name'] ?? $buyer['name'], $details['consignee_address'] ?? null,
            $details['consignee_gstin'] ?? null, $details['consignee_state'] ?? null);
    }

    /** Whether goods to or from this party cross a state border. Unknown states count as ours. */
    public static function interstate(?string $gstin, ?string $state): bool
    {
        $ours = GstState::code(config('company.gstin'), config('company.state'));
        $theirs = GstState::code($gstin, $state);

        return $ours && $theirs && $ours !== $theirs;
    }

    protected static function row($item, float $gstRate, ?string $detail): array
    {
        [$unit, $decimals] = self::UNITS[$item->unit] ?? [strtoupper((string) $item->unit), 3];
        $quantity = $item->quantity === null ? null : (float) $item->quantity;
        $rate = $item->rate === null ? null : (float) $item->rate;
        $inclusive = $rate === null ? null : $rate * (1 + $gstRate / 100);

        return [
            'description' => $item->description,
            'detail' => $detail,
            'hsn' => $item->hsn_code ?? null,
            'quantity' => $quantity,
            'unit' => $unit,
            'qty' => $quantity === null ? null : self::qty($quantity, $decimals).' '.$unit,
            'rate' => $rate === null ? null : self::rate($rate),
            'rate_incl' => $inclusive === null ? null : Money::format($inclusive),
            'per' => $quantity === null ? null : $unit,
            'amount' => (float) $item->amount,
            'gst_rate' => $gstRate,
        ];
    }

    /** Subtotal, tax lines, HSN summary and totals. Extras (discount, freight…) carry the same GST as the goods. */
    protected static function amounts(Collection $items, bool $interstate, string $side, float $roundOff, array $extras = []): array
    {
        $items = $items->values();
        $extra = round(array_sum($extras), 2);
        $taxed = $items->map(fn ($i) => ['gst_rate' => $i['gst_rate'], 'amount' => $i['amount'], 'hsn' => $i['hsn'] ?? null]);
        if ($extra != 0.0) {
            $taxed->push(['gst_rate' => $items->first()['gst_rate'] ?? 0, 'amount' => $extra, 'hsn' => null]);
        }

        $byRate = TradeDocument::taxByRate($taxed, $interstate);
        $charges = [];
        foreach ($byRate as $t) {
            if ($t['rate'] <= 0) {
                continue;
            }
            $parts = $interstate ? ['IGST' => [$t['rate'], $t['igst']]] : ['CGST' => [$t['rate'] / 2, $t['cgst']], 'SGST' => [$t['rate'] / 2, $t['sgst']]];
            foreach ($parts as $name => [$percent, $amount]) {
                $percent = self::trim($percent);
                $label = $side === 'Input' ? ($name === 'IGST' ? 'I GST' : $name)." INPUT @ {$percent}%" : "Output $name {$percent}%";
                $charges[] = ['label' => $label, 'rate' => $percent, 'amount' => $amount];
            }
        }

        $tax = round(array_sum(array_column($byRate, 'tax')), 2);
        $taxable = round(array_sum(array_column($byRate, 'taxable')), 2);
        $units = $items->pluck('unit', null)->filter()->unique();
        $quantities = $items->whereNotNull('quantity');
        $first = $quantities->first();

        return [
            'items' => $items->all(),
            'subtotal' => $items->count() > 1 || $extras ? round($items->sum('amount'), 2) : null,
            'extras' => $extras,
            'charges' => $charges,
            'round_off' => $roundOff,
            'taxable' => $taxable,
            'tax' => $tax,
            'cgst' => round(array_sum(array_column($byRate, 'cgst')), 2),
            'sgst' => round(array_sum(array_column($byRate, 'sgst')), 2),
            'igst' => round(array_sum(array_column($byRate, 'igst')), 2),
            'interstate' => $interstate,
            'total' => round($taxable + $tax + $roundOff, 2),
            // Pieces and sets can't be added up, so a total shows only when every line has the same unit.
            'total_qty' => $first && $units->count() === 1 ? self::qty($quantities->sum('quantity'), str_contains($first['qty'], '.') ? 3 : 0).' '.$first['unit'] : null,
            'hsn_rows' => self::hsnRows($taxed, $byRate, $interstate),
        ];
    }

    /** Taxable value and tax per HSN. Any paisa lost in splitting goes to the largest line of that rate, so the columns add up. */
    protected static function hsnRows(Collection $taxed, array $byRate, bool $interstate): array
    {
        $rows = $taxed->groupBy(fn ($i) => $i['hsn'].'|'.$i['gst_rate'])->map(function ($group) use ($interstate) {
            $taxable = round($group->sum('amount'), 2);

            return ['hsn' => $group->first()['hsn'], 'rate' => (float) $group->first()['gst_rate'], 'taxable' => $taxable]
                + VoucherLines::gst($taxable, $group->first()['gst_rate'], $interstate);
        })->values()->all();

        foreach ($byRate as $t) {
            $keys = array_keys(array_filter($rows, fn ($r) => $r['rate'] === $t['rate']));
            usort($keys, fn ($a, $b) => $rows[$b]['taxable'] <=> $rows[$a]['taxable']);
            foreach (['cgst', 'sgst', 'igst', 'tax'] as $part) {
                $sum = array_sum(array_map(fn ($k) => $rows[$k][$part], $keys));
                $rows[$keys[0]][$part] = round($rows[$keys[0]][$part] + $t[$part] - $sum, 2);
            }
        }

        return $rows;
    }

    /** "67 PKT *45 PCS", when a line is whole packs of a product. */
    protected static function packing($item): ?string
    {
        $each = (int) ($item->product?->pieces_per_pack ?? 0);
        $quantity = (float) $item->quantity;

        return $each > 1 && $quantity >= $each && fmod($quantity, $each) == 0.0 && $item->unit === 'pcs' ? ($quantity / $each)." PKT *{$each} PCS" : null;
    }

    protected static function qty(float $quantity, int $decimals): string
    {
        return Money::format($quantity, $decimals === 0 && floor($quantity) != $quantity ? 3 : $decimals);
    }

    /** Two decimals, or three when the rate has them. */
    protected static function rate(float $rate): string
    {
        return Money::format($rate, abs(round($rate, 2) - $rate) > 0.0001 ? 3 : 2);
    }

    protected static function trim(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    public static function date(mixed $date, string $format = 'j-M-y'): ?string
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }

    /** "Seven Thousand Six Hundred Seventy Four INR and Eighty Four paise Only" */
    public static function words(float $amount): string
    {
        $words = str_replace(['Rupees ', '-'], ['', ' '], Money::inWords($amount));

        return str_contains($words, ' Paise Only')
            ? preg_replace('/ and (.*) Paise Only$/', ' INR and $1 paise Only', $words)
            : preg_replace('/ Only$/', ' INR Only', $words);
    }
}
