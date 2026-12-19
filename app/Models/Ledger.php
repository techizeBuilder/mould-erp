<?php

namespace App\Models;

use App\Models\Concerns\HasMasterCode;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** An account in the books. Balances are signed with debit positive. */
class Ledger extends Model
{
    use HasMasterCode;

    public const CODE_PREFIX = 'LED';

    public const STATUSES = [
        'active' => 'Active',
        'inactive' => 'Inactive',
    ];

    /** Shown in plain words; the accounting term is in brackets for the accountant. */
    public const NATURES = [
        'asset' => 'What we own / are owed (Assets)',
        'liability' => 'What we owe (Liabilities & Capital)',
        'income' => 'Money earned (Income)',
        'expense' => 'Money spent (Expenses)',
    ];

    /** Every type of account, under its nature. */
    public const GROUPS = [
        'cash' => ['label' => 'Cash in Hand', 'nature' => 'asset'],
        'bank' => ['label' => 'Bank Accounts', 'nature' => 'asset'],
        'debtors' => ['label' => 'Customers (they owe us)', 'nature' => 'asset'],
        'stock' => ['label' => 'Stock / Goods in Hand', 'nature' => 'asset'],
        'fixed_assets' => ['label' => 'Machines, Moulds & Building', 'nature' => 'asset'],
        'investments' => ['label' => 'Investments', 'nature' => 'asset'],
        'loans_advances' => ['label' => 'Loans & Advances We Gave', 'nature' => 'asset'],
        'deposits' => ['label' => 'Deposits We Paid', 'nature' => 'asset'],
        'current_assets' => ['label' => 'Other Things We Own', 'nature' => 'asset'],

        'capital' => ['label' => "Owner's Capital", 'nature' => 'liability'],
        'reserves' => ['label' => 'Profit Kept in Business', 'nature' => 'liability'],
        'bank_od' => ['label' => 'Bank Overdraft / Cash Credit', 'nature' => 'liability'],
        'secured_loans' => ['label' => 'Loans Taken (with security)', 'nature' => 'liability'],
        'unsecured_loans' => ['label' => 'Loans Taken (without security)', 'nature' => 'liability'],
        'creditors' => ['label' => 'Suppliers (we owe them)', 'nature' => 'liability'],
        'duties_taxes' => ['label' => 'Taxes (GST, TDS)', 'nature' => 'liability'],
        'provisions' => ['label' => 'Amounts Set Aside', 'nature' => 'liability'],
        'current_liabilities' => ['label' => 'Other Amounts We Owe', 'nature' => 'liability'],

        'sales' => ['label' => 'Sales', 'nature' => 'income'],
        'direct_income' => ['label' => 'Other Business Income', 'nature' => 'income'],
        'indirect_income' => ['label' => 'Other Income (interest etc.)', 'nature' => 'income'],

        'purchase' => ['label' => 'Purchases', 'nature' => 'expense'],
        'direct_expenses' => ['label' => 'Factory Expenses (power, wages, freight)', 'nature' => 'expense'],
        'indirect_expenses' => ['label' => 'Office Expenses (salary, rent, office)', 'nature' => 'expense'],
    ];

    /** Money accounts: what receipts, payments and contra move money through. */
    public const CASH_GROUPS = ['cash', 'bank', 'bank_od'];

    public const BANK_GROUPS = ['bank', 'bank_od'];

    /** Groups whose ledgers are people or companies. */
    public const PARTY_GROUPS = ['debtors', 'creditors', 'secured_loans', 'unsecured_loans', 'loans_advances'];

    protected $fillable = [
        'name', 'ledger_group', 'opening_balance', 'opening_type', 'contact_person', 'phone', 'email', 'address', 'state',
        'gstin', 'pan', 'bank_name', 'account_number', 'ifsc', 'status', 'remarks',
    ];

    protected function casts(): array
    {
        return ['opening_balance' => 'decimal:2'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(VoucherLine::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public static function system(string $key): self
    {
        return self::where('system_key', $key)->firstOrFail();
    }

    /** Where the paise dropped or added to make a bill a whole rupee go. Made the first time it is needed. */
    public static function roundOff(): self
    {
        if ($ledger = self::where('system_key', 'round_off')->first()) {
            return $ledger;
        }

        $ledger = new self(['name' => self::where('name', 'Round Off')->exists() ? 'Round Off (bills)' : 'Round Off', 'ledger_group' => 'indirect_expenses', 'status' => 'active']);
        $ledger->system_key = 'round_off';
        $ledger->save();

        return $ledger;
    }

    /** Group labels under their nature, for a select with optgroups. */
    public static function groupOptions(): array
    {
        $options = [];
        foreach (self::GROUPS as $key => $group) {
            $options[self::NATURES[$group['nature']]][$key] = $group['label'];
        }

        return $options;
    }

    /** Creates or refreshes the debtor ledger that goes with a customer. */
    public static function syncCustomer(Customer $customer): self
    {
        $ledger = self::firstOrNew(['customer_id' => $customer->id]);
        $ledger->customer_id = $customer->id;

        $taken = self::where('name', $customer->company_name)->when($ledger->exists, fn ($q) => $q->whereKeyNot($ledger->id))->exists();
        $ledger->name = $taken ? "{$customer->company_name} ({$customer->code})" : $customer->company_name;
        $ledger->ledger_group = 'debtors';
        $ledger->fill($customer->only(['contact_person', 'phone', 'email', 'address', 'state', 'gstin']));
        $ledger->status ??= 'active';
        $ledger->created_by ??= $customer->created_by;
        $ledger->save();

        return $ledger;
    }

    /** Adds total_debit / total_credit, counting vouchers up to $upTo when given. */
    public function scopeWithTotals(Builder $query, Carbon|string|null $upTo = null): void
    {
        $dated = fn ($q) => $q->when($upTo, fn ($q) => $q->whereHas('voucher', fn ($v) => $v->whereDate('voucher_date', '<=', $upTo)));

        $query->withSum(['lines as total_debit' => $dated], 'debit')->withSum(['lines as total_credit' => $dated], 'credit');
    }

    public function signedOpening(): float
    {
        return round((float) $this->opening_balance * ($this->opening_type === 'cr' ? -1 : 1), 2);
    }

    /** Signed balance; needs scopeWithTotals. */
    public function closing(): float
    {
        return round($this->signedOpening() + (float) $this->total_debit - (float) $this->total_credit, 2);
    }

    /** Signed balance brought forward into $from: the opening plus everything dated before it. */
    public function balanceBefore(Carbon|string $from): float
    {
        $before = fn (string $column) => (float) $this->lines()->whereHas('voucher', fn ($v) => $v->whereDate('voucher_date', '<', $from))->sum($column);

        return round($this->signedOpening() + $before('debit') - $before('credit'), 2);
    }

    public function nature(): string
    {
        return self::GROUPS[$this->ledger_group]['nature'] ?? 'asset';
    }

    /**
     * A balance in everyday words for this kind of account, e.g. "Owes us ₹5,000.00",
     * "₹12,000.00 available", "We owe ₹8,000.00". $signed is debit-positive.
     */
    public function balanceText(float|string|null $signed): string
    {
        $signed = round((float) $signed, 2);
        if ($signed == 0) {
            return 'Nil';
        }

        $amount = '₹'.Money::format(abs($signed));
        $plus = $signed > 0;

        return match ($this->ledger_group) {
            'debtors' => $plus ? "Owes us $amount" : "Paid us $amount in advance",
            'creditors' => $plus ? "We paid $amount in advance" : "We owe $amount",
            'cash', 'bank' => $plus ? "$amount available" : "Overdrawn by $amount",
            'bank_od', 'secured_loans', 'unsecured_loans' => $plus ? "$amount extra paid" : "Loan due $amount",
            'duties_taxes' => $plus ? "Tax credit $amount" : "Tax to pay $amount",
            'capital', 'reserves' => $plus ? "Withdrawn $amount" : $amount,
            default => match ($this->nature()) {
                'income' => $plus ? "Reduced by $amount" : "Earned $amount",
                'expense' => $plus ? "Spent $amount" : "Reduced by $amount",
                'liability' => $plus ? "$amount (overpaid)" : "We owe $amount",
                default => $plus ? $amount : "$amount (negative)",
            },
        };
    }

    /** Text colour for balanceText(): green is good for us, amber is money to collect, red is money we owe. */
    public function balanceTone(float|string|null $signed): string
    {
        $signed = round((float) $signed, 2);

        return match (true) {
            $signed == 0 => 'text-slate-500',
            $this->ledger_group === 'debtors' && $signed > 0 => 'text-amber-700',
            $this->nature() === 'liability' && $signed < 0 => 'text-red-700',
            in_array($this->ledger_group, ['cash', 'bank'], true) && $signed < 0 => 'text-red-700',
            default => 'text-emerald-700',
        };
    }

    /** What the two sides of this account's statement mean, in plain words. */
    public function columnLabels(): array
    {
        return match ($this->ledger_group) {
            'debtors' => ['debit' => 'Billed to them', 'credit' => 'Received from them'],
            'creditors' => ['debit' => 'Paid to them', 'credit' => 'Their bills'],
            'cash', 'bank', 'bank_od' => ['debit' => 'Money in', 'credit' => 'Money out'],
            default => match ($this->nature()) {
                'income' => ['debit' => 'Reduced', 'credit' => 'Earned'],
                'expense' => ['debit' => 'Spent', 'credit' => 'Reduced'],
                'liability' => ['debit' => 'Paid / reduced', 'credit' => 'Added'],
                default => ['debit' => 'Added', 'credit' => 'Reduced'],
            },
        };
    }

    public function groupLabel(): string
    {
        return self::GROUPS[$this->ledger_group]['label'] ?? (string) $this->ledger_group;
    }

    public function isCustomerLedger(): bool
    {
        return (bool) $this->customer_id;
    }

    public function isSystem(): bool
    {
        return (bool) $this->system_key;
    }

    /** Vouchers post to the ledger's name and group by rule, so these can't change. */
    public function isLocked(): bool
    {
        return $this->isSystem() || $this->isCustomerLedger();
    }
}
