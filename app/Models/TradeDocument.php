<?php

namespace App\Models;

use App\Support\VoucherLines;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * A credit note, debit note, purchase order or delivery note. Notes are posted to the books;
 * purchase orders and delivery notes are documents only.
 */
class TradeDocument extends Model
{
    /**
     * uri: routes and list name; module: whose rights apply; title: printed heading (editable per document);
     * first: the number suggested when there is none yet; groups: ledger groups the party may be in.
     */
    public const TYPES = [
        'credit_note' => ['label' => 'Credit Note', 'uri' => 'credit-notes', 'module' => 'credit_notes', 'title' => 'Tax Invoice', 'first' => 'VRP-CN-01',
            'party' => 'Party (bill to)', 'groups' => ['debtors', 'creditors'], 'hint' => 'Reduces what the party owes us (return, rate difference, or their debit note).'],
        'debit_note' => ['label' => 'Debit Note', 'uri' => 'debit-notes', 'module' => 'debit_notes', 'title' => 'Debit Note', 'first' => '1',
            'party' => 'Party (bill to)', 'groups' => ['debtors', 'creditors'], 'hint' => 'Increases what a customer owes us, or reduces what we owe a supplier.'],
        'purchase_order' => ['label' => 'Purchase Order', 'uri' => 'purchase-orders', 'module' => 'purchase_orders', 'title' => 'PURCHASE ORDER', 'first' => '1',
            'party' => 'Supplier (bill from)', 'groups' => ['creditors'], 'hint' => 'An order to a supplier. It does not change accounts or stock.'],
        'delivery_note' => ['label' => 'Delivery Challan', 'uri' => 'delivery-challans', 'module' => 'delivery_challans', 'title' => 'DELIVERY NOTE', 'first' => 'DSC/{fy}/1',
            'party' => 'Party (bill to)', 'groups' => ['debtors', 'creditors'], 'hint' => 'Goods sent out for repair, job work or delivery. It does not change accounts or stock.'],
    ];

    protected $fillable = ['number', 'title', 'doc_date', 'party_ledger_id', 'party', 'details', 'is_interstate'];

    protected function casts(): array
    {
        return [
            'doc_date' => 'date', 'party' => 'array', 'details' => 'array', 'is_interstate' => 'boolean',
            'taxable_amount' => 'decimal:2', 'tax_amount' => 'decimal:2', 'round_off' => 'decimal:2', 'total' => 'decimal:2',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(TradeDocumentItem::class)->orderBy('sort')->orderBy('id');
    }

    public function partyLedger(): BelongsTo
    {
        return $this->belongsTo(Ledger::class, 'party_ledger_id');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function definition(): array
    {
        return self::TYPES[$this->type];
    }

    public function label(): string
    {
        return $this->definition()['label'];
    }

    public function module(): string
    {
        return $this->definition()['module'];
    }

    public function isNote(): bool
    {
        return in_array($this->type, ['credit_note', 'debit_note'], true);
    }

    public function routeTo(string $action): string
    {
        return route('documents.'.$this->definition()['uri'].'.'.$action, $this);
    }

    /** The next number in the series last used: "VRP-CN-07" → "VRP-CN-08". */
    public static function nextNumber(string $type): string
    {
        $last = self::where('type', $type)->latest('id')->value('number');
        if (! $last || ! preg_match('/^(.*?)(\d+)$/s', $last, $m)) {
            $year = now()->month >= 4 ? now()->year : now()->year - 1;

            return str_replace('{fy}', $year.'-'.substr((string) ($year + 1), -2), self::TYPES[$type]['first']);
        }

        $n = (int) $m[2];
        do {
            $number = $m[1].str_pad((string) ++$n, strlen($m[2]), '0', STR_PAD_LEFT);
        } while (self::where('type', $type)->where('number', $number)->exists());

        return $number;
    }

    /** Taxable value and GST of the lines, per GST rate. @return list<array{rate: float, taxable: float, cgst: float, sgst: float, igst: float, tax: float, total: float}> */
    public static function taxByRate(iterable $items, bool $interstate): array
    {
        return collect($items)->groupBy(fn ($i) => (string) (float) data_get($i, 'gst_rate'))->sortKeysDesc(SORT_NUMERIC)
            ->map(fn ($rows, $rate) => ['rate' => (float) $rate, 'taxable' => $t = round($rows->sum(fn ($i) => (float) data_get($i, 'amount')), 2)] + VoucherLines::gst($t, $rate, $interstate))
            ->values()->all();
    }

    /** Saves the document with its lines and totals, and puts a note in the books. */
    public function store(array $items, bool $roundOff): static
    {
        return DB::transaction(function () use ($items, $roundOff) {
            $tax = collect(self::taxByRate($items, $this->is_interstate));
            $exact = round($tax->sum('total'), 2);
            $this->taxable_amount = $tax->sum('taxable');
            $this->tax_amount = $tax->sum('tax');
            $this->round_off = $roundOff ? round(round($exact) - $exact, 2) : 0;
            $this->total = round($exact + (float) $this->round_off, 2);
            $this->save();
            $this->items()->delete();
            $this->items()->createMany($items);

            if ($this->isNote()) {
                $this->postToBooks($tax->sum('cgst'), $tax->sum('sgst'), $tax->sum('igst'));
            }

            return $this;
        });
    }

    /**
     * Credit note: Cr party; Dr sales and output GST. Debit note: the reverse. With a supplier, purchases and
     * input GST are used instead, as the goods were bought and not sold.
     */
    protected function postToBooks(float $cgst, float $sgst, float $igst): void
    {
        $supplier = $this->partyLedger()->value('ledger_group') === 'creditors';
        $credit = $this->type === 'credit_note';
        $line = fn (int $ledger, float $amount, bool $debit) => ['ledger_id' => $ledger, 'debit' => $debit ? round($amount, 2) : 0.0, 'credit' => $debit ? 0.0 : round($amount, 2)];

        $lines = [
            $line($this->party_ledger_id, (float) $this->total, ! $credit),
            $line(Ledger::system($supplier ? 'purchase' : 'sales')->id, (float) $this->taxable_amount, $credit),
        ];
        foreach (['cgst' => $cgst, 'sgst' => $sgst, 'igst' => $igst] as $part => $amount) {
            if (round($amount, 2) > 0) {
                $lines[] = $line(Ledger::system(($supplier ? 'input_' : 'output_').$part)->id, $amount, $credit);
            }
        }
        if ((float) $this->round_off != 0) {
            $lines[] = $line(Ledger::roundOff()->id, abs((float) $this->round_off), ((float) $this->round_off > 0) === $credit);
        }

        $voucher = $this->voucher ?? new Voucher;
        $voucher->type = 'journal';
        $voucher->source = 'document';
        $voucher->created_by ??= $this->created_by;
        $against = $this->details['original_invoice'] ?? null;
        $voucher->fill([
            'voucher_date' => $this->doc_date, 'reference' => $this->number,
            'narration' => mb_substr("{$this->label()} {$this->number} – {$this->party['name']}".($against ? " against {$against}" : ''), 0, 500),
        ]);
        $voucher->post($lines, (float) $this->total);

        $this->forceFill(['voucher_id' => $voucher->id])->save();
    }

    /** Deletes the document and takes a note out of the books. */
    public function remove(): void
    {
        DB::transaction(function () {
            $voucher = $this->voucher;
            $this->delete();
            $voucher?->delete();
        });
    }
}
