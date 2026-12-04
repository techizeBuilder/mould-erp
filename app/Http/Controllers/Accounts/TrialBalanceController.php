<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\Ledger;
use App\Support\VoucherLines;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * "Balance Summary": every account's balance on a date, grouped the way a business owner thinks
 * about it. The formal trial balance (debit / credit columns) is kept below for the accountant.
 */
class TrialBalanceController extends Controller
{
    /** Plain sections, in reading order: key => [title, hint, account types]. */
    protected const SECTIONS = [
        'money' => ['Money you have', 'Cash and bank balances.', ['cash', 'bank']],
        'receivable' => ['Customers owe you', 'Billed but not yet paid.', ['debtors']],
        'payable' => ['You owe suppliers', 'Their bills you have not paid yet.', ['creditors']],
        'loans' => ['Loans & overdraft', 'Money borrowed that is still to be repaid.', ['bank_od', 'secured_loans', 'unsecured_loans']],
        'taxes' => ['Taxes (GST, TDS)', 'Tax collected or paid that is still to be settled.', ['duties_taxes']],
        'income' => ['Income so far', 'Sales and other money earned.', ['sales', 'direct_income', 'indirect_income']],
        'expenses' => ['Expenses so far', 'Purchases and money spent.', ['purchase', 'direct_expenses', 'indirect_expenses']],
        'owned' => ['Other things you own', 'Stock, machines, deposits, loans you gave, investments.', ['stock', 'fixed_assets', 'investments', 'loans_advances', 'deposits', 'current_assets']],
        'capital' => ["Owner's money & other dues", 'Capital put in, profit kept, and other amounts owed.', ['capital', 'reserves', 'provisions', 'current_liabilities']],
    ];

    public function __invoke(Request $request)
    {
        $data = $request->validate(['as_of' => ['nullable', 'date']]);
        $asOf = Carbon::parse($data['as_of'] ?? today());

        // Accounts with nothing on them don't belong on the statement.
        $ledgers = Ledger::query()->withTotals($asOf)->orderBy('name')->get()->filter(fn (Ledger $l) => $l->closing() != 0);
        $sum = fn (array $groups) => round($ledgers->whereIn('ledger_group', $groups)->sum(fn (Ledger $l) => $l->closing()), 2);

        $plain = collect(self::SECTIONS)
            ->map(fn (array $s, string $key) => ['key' => $key, 'title' => $s[0], 'hint' => $s[1], 'ledgers' => $ledgers->whereIn('ledger_group', $s[2])->values(), 'total' => $sum($s[2])])
            ->filter(fn (array $s) => $s['ledgers']->isNotEmpty());

        // Income is credit (negative) and expenses debit (positive), so profit = −(income + expenses).
        $income = -$sum(self::SECTIONS['income'][2]);
        $expenses = $sum(self::SECTIONS['expenses'][2]);

        $sections = collect(Ledger::GROUPS)
            ->map(fn (array $group, string $key) => ['label' => $group['label'], 'nature' => $group['nature'], 'ledgers' => $ledgers->where('ledger_group', $key)->values()])
            ->filter(fn (array $section) => $section['ledgers']->isNotEmpty());

        $debit = round($ledgers->sum(fn (Ledger $l) => max($l->closing(), 0)), 2);
        $credit = round($ledgers->sum(fn (Ledger $l) => max(-$l->closing(), 0)), 2);

        return view('accounts.trial-balance', [
            'asOf' => $asOf,
            'plain' => $plain,
            'cards' => [
                'money' => $sum(self::SECTIONS['money'][2]),
                'receivable' => max($sum(['debtors']), 0),
                'payable' => max(-$sum(['creditors']), 0),
                'profit' => round($income - $expenses, 2),
            ],
            // Bill photos from the gate not yet entered, per side, shown on the To receive / To pay cards.
            'newUploads' => \App\Models\BillUpload::whereIn('status', ['new', 'checked'])->selectRaw('direction, count(*) as n')->groupBy('direction')->pluck('n', 'direction'),
            'sections' => $sections,
            'debit' => $debit,
            'credit' => $credit,
            // Entries always balance, so any gap comes from the opening balances.
            'difference' => VoucherLines::paise($debit) === VoucherLines::paise($credit) ? 0.0 : round($debit - $credit, 2),
        ]);
    }
}
