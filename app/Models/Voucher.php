<?php

namespace App\Models;

use App\Support\VoucherLines;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** A double-entry transaction: its lines always balance. */
class Voucher extends Model
{
    /**
     * prefix: numbering; main / counter: the form's two ledger fields and which ledger groups each
     * accepts (null = any group other than a money account). Journal has free lines instead.
     */
    public const TYPES = [
        'receipt' => ['label' => 'Money Received', 'prefix' => 'RCT', 'hint' => 'A customer (or anyone) paid you.', 'main' => 'Received into (cash / bank)', 'counter' => 'Received from'],
        'payment' => ['label' => 'Money Paid', 'prefix' => 'PAY', 'hint' => 'You paid a supplier, an expense or salary.', 'main' => 'Paid from (cash / bank)', 'counter' => 'Paid to / for'],
        'contra' => ['label' => 'Cash ↔ Bank Transfer', 'prefix' => 'CNT', 'hint' => 'Cash deposited in the bank, cash withdrawn, or bank to bank.', 'main' => 'Moved to', 'counter' => 'Moved from'],
        'sales' => ['label' => 'Sale Bill', 'prefix' => 'SAL', 'hint' => 'You sold goods to a customer (with GST).', 'main' => 'Customer', 'counter' => 'Sale of'],
        'purchase' => ['label' => 'Purchase Bill', 'prefix' => 'PUR', 'hint' => 'You bought goods or got a bill from a supplier (with GST).', 'main' => 'Supplier', 'counter' => 'Bought / spent on'],
        'journal' => ['label' => 'Adjustment', 'prefix' => 'JRN', 'hint' => 'Corrections that move no money — usually done by your accountant.'],
    ];

    /** How money was received or paid. */
    public const PAYMENT_MODES = [
        'cash' => 'Cash',
        'upi' => 'UPI',
        'bank_transfer' => 'Bank transfer (NEFT / RTGS / IMPS)',
        'cheque' => 'Cheque',
        'card' => 'Card',
    ];

    public const GST_RATES = [0, 5, 12, 18, 28];

    /** What a bill can be for. Required on sale and purchase bills; "products" bills list Product Master items. */
    public const BILL_FOR = [
        'sales' => [
            'products' => 'Products sold (bottles, jars, preforms, caps…)',
            'mould' => 'Mould / tooling charges',
            'job_work' => 'Job work / moulding service',
            'scrap' => 'Scrap / waste sale',
            'other' => 'Other',
        ],
        'purchase' => [
            'raw_material' => 'Raw material (resin, masterbatch)',
            'products' => 'Products bought for resale',
            'packing' => 'Packing material',
            'mould' => 'Mould / tooling',
            'machinery' => 'Machinery / equipment',
            'consumables' => 'Consumables & spares',
            'service' => 'Service / job work / repair',
            'expense' => 'Expense (power, rent, freight…)',
            'other' => 'Other',
        ],
    ];

    protected $fillable = ['voucher_date', 'reference', 'narration', 'main_ledger_id', 'counter_ledger_id', 'taxable_amount', 'gst_rate', 'is_interstate', 'payment_mode', 'bill_for'];

    protected function casts(): array
    {
        return [
            'voucher_date' => 'date',
            'amount' => 'decimal:2',
            'taxable_amount' => 'decimal:2',
            'gst_rate' => 'decimal:2',
            'is_interstate' => 'boolean',
            'round_off' => 'decimal:2',
            'print_details' => 'array',
        ];
    }

    /** Ledger groups a field may use for this voucher type. */
    public static function allowedGroups(string $type, string $field): array
    {
        $cash = Ledger::CASH_GROUPS;
        $other = array_values(array_diff(array_keys(Ledger::GROUPS), $cash));

        return match ("$type.$field") {
            'receipt.main', 'payment.main', 'contra.main', 'contra.counter' => $cash,
            'receipt.counter', 'payment.counter' => $other,
            'sales.main' => ['debtors', ...$cash],
            'sales.counter' => ['sales', 'direct_income', 'indirect_income'],
            'purchase.main' => ['creditors', ...$cash],
            'purchase.counter' => ['purchase', 'direct_expenses', 'indirect_expenses', 'fixed_assets', 'stock'],
            default => array_keys(Ledger::GROUPS),
        };
    }

    public function lines(): HasMany
    {
        return $this->hasMany(VoucherLine::class);
    }

    /** A bill's item lines. */
    public function items(): HasMany
    {
        return $this->hasMany(VoucherItem::class)->orderBy('sort')->orderBy('id');
    }

    /** The bill photo uploaded at the gate that this bill was entered from. */
    public function billUpload(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(BillUpload::class);
    }

    /** How a POS bill's goods leave the factory, with its gate pass. */
    public function dispatch(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Dispatch::class);
    }

    /** The sales order a sale bill was raised against. */
    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    /** A bill made at the POS counter: its stock and payment are handled there (cancel it from POS, not here). */
    public function isPos(): bool
    {
        return $this->source === 'pos';
    }

    /** The Money Received entry made when a POS bill was paid at the counter. */
    public function posReceipt(): BelongsTo
    {
        return $this->belongsTo(self::class, 'pos_receipt_id');
    }

    /** The credit / debit note this entry was made for: it is changed there, not here. */
    public function tradeDocument(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(TradeDocument::class);
    }

    public function isBill(): bool
    {
        return in_array($this->type, ['sales', 'purchase'], true);
    }

    public function billForLabel(): ?string
    {
        return self::BILL_FOR[$this->type][$this->bill_for] ?? null;
    }

    public function mainLedger(): BelongsTo
    {
        return $this->belongsTo(Ledger::class, 'main_ledger_id');
    }

    public function counterLedger(): BelongsTo
    {
        return $this->belongsTo(Ledger::class, 'counter_ledger_id');
    }

    /** The order (won quotation) a payment was received against. */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function paymentModeLabel(): ?string
    {
        return self::PAYMENT_MODES[$this->payment_mode] ?? null;
    }

    /** One plain sentence saying what happened, e.g. "₹5,000.00 received from Acme into Cash in Hand". */
    public function summary(): string
    {
        $amount = '₹'.\App\Support\Money::format($this->amount);
        $main = $this->mainLedger?->name;
        $counter = $this->counterLedger?->name;
        $via = $this->paymentModeLabel() ? ' by '.$this->paymentModeLabel() : '';

        return match ($this->type) {
            'receipt' => "$amount received from $counter into $main$via",
            'payment' => "$amount paid to $counter from $main$via",
            'contra' => "$amount moved from $counter to $main",
            'sales' => "Sale bill to $main for $amount".($this->taxable_amount !== null ? ' (including GST)' : ''),
            'purchase' => "Purchase bill from $main for $amount".($this->taxable_amount !== null ? ' (including GST)' : ''),
            default => "Adjustment of $amount",
        };
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function nextCode(string $type): string
    {
        $prefix = self::TYPES[$type]['prefix'].'-';
        $number = 1;

        $last = self::where('code', 'like', $prefix.'%')->orderByDesc('id')->value('code');
        if ($last && preg_match('/(\d+)$/', $last, $m)) {
            $number = (int) $m[1] + 1;
        }

        do {
            $code = $prefix.str_pad((string) $number++, 4, '0', STR_PAD_LEFT);
        } while (self::where('code', $code)->exists());

        return $code;
    }

    /**
     * Saves the voucher and replaces its lines together, refusing anything that doesn't balance.
     * $amount is the bill's own total, where a round-off line makes the debit side differ from it.
     */
    public function post(array $lines, ?float $amount = null): static
    {
        if (! VoucherLines::isBalanced($lines)) {
            throw new InvalidArgumentException('A voucher must have equal debits and credits.');
        }

        return DB::transaction(function () use ($lines, $amount) {
            $this->code ??= self::nextCode($this->type);
            $this->amount = $amount ?? VoucherLines::total($lines, 'debit');
            $this->save();
            $this->lines()->delete();
            $this->lines()->createMany($lines);

            return $this;
        });
    }

    /** Sales, purchase and journal have no single counterparty field worth a blank in the list. */
    public function particulars(): string
    {
        if ($this->type === 'journal') {
            return $this->lines->map(fn (VoucherLine $l) => $l->ledger->name)->unique()->take(3)->join(', ');
        }

        return $this->partyLedger()?->name ?? '—';
    }

    /** The ledger a reader thinks of as "who this was with". */
    public function partyLedger(): ?Ledger
    {
        return in_array($this->type, ['sales', 'purchase'], true) ? $this->mainLedger : $this->counterLedger;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type]['label'] ?? (string) $this->type;
    }

    public function typeTone(): string
    {
        return match ($this->type) {
            'receipt', 'sales' => 'bg-emerald-50 text-emerald-700',
            'payment', 'purchase' => 'bg-amber-50 text-amber-700',
            'contra' => 'bg-sky-50 text-sky-700',
            default => 'bg-slate-100 text-slate-600',
        };
    }
}
