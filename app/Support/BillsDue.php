<?php

namespace App\Support;

use App\Models\Ledger;
use App\Models\SalesOrder;
use App\Models\Voucher;
use App\Models\VoucherLine;
use Illuminate\Support\Collection;

/**
 * What is waiting to be billed or settled, offered as suggestions on the money-entry forms:
 * approved sales orders not yet fully billed, and sale / purchase bills not yet fully paid.
 */
class BillsDue
{
    /** Below this, a difference is rounding, not money due. */
    protected const TOLERANCE = 0.5;

    /**
     * Approved sales orders whose sale bills don't yet add up to the order total.
     *
     * @return Collection<int, array{order: SalesOrder, billed: float, remaining: float}>
     */
    public static function ordersToBill(int $limit = 10): Collection
    {
        return SalesOrder::with('customer:id,company_name')
            ->where('status', 'approved')
            ->withSum(['bills as billed' => fn ($q) => $q->where('type', 'sales')], 'amount')
            ->orderBy('order_date')->orderBy('id')
            ->get()
            ->map(fn (SalesOrder $o) => [
                'order' => $o,
                'billed' => round((float) $o->billed, 2),
                'remaining' => round((float) $o->total - (float) $o->billed, 2),
            ])
            ->filter(fn ($row) => $row['remaining'] > self::TOLERANCE)
            ->take($limit)
            ->values();
    }

    /**
     * Sale bills (money to receive) or purchase bills (money to pay) that are still open. Payments aren't tied
     * to a bill, so each party's receipts / payments settle their oldest bills first.
     *
     * @param  'sales'|'purchase'  $type
     * @return Collection<int, array{bill: Voucher, party: Ledger, due: float}>
     */
    public static function unpaidBills(string $type, int $limit = 10): Collection
    {
        $partyGroup = $type === 'sales' ? 'debtors' : 'creditors';
        // A customer's bills are debits on their account and what they pay is a credit; a supplier the reverse.
        $settles = $type === 'sales' ? 'credit' : 'debit';
        $settlesOpening = $type === 'sales' ? 'cr' : 'dr';

        $bills = Voucher::where('type', $type)
            ->whereHas('mainLedger', fn ($q) => $q->where('ledger_group', $partyGroup))
            ->orderBy('voucher_date')->orderBy('id')
            ->get(['id', 'code', 'type', 'bill_for', 'voucher_date', 'reference', 'main_ledger_id', 'amount', 'pos_receipt_id'])
            ->groupBy('main_ledger_id');

        if ($bills->isEmpty()) {
            return collect();
        }

        $parties = Ledger::whereIn('id', $bills->keys())->get()->keyBy('id');
        $paid = VoucherLine::whereIn('ledger_id', $bills->keys())
            ->whereHas('voucher', fn ($q) => $q->where('type', '!=', $type))
            ->groupBy('ledger_id')->selectRaw("ledger_id, SUM($settles) as total")->pluck('total', 'ledger_id');
        // Money taken at the POS counter settles its own bill first; only what is left over goes to older bills.
        $ownReceipts = Voucher::whereIn('id', $bills->flatten()->pluck('pos_receipt_id')->filter())->pluck('amount', 'id');

        $open = collect();
        foreach ($bills as $ledgerId => $partyBills) {
            $party = $parties[$ledgerId];
            $opening = (float) $party->opening_balance;
            $own = $partyBills->mapWithKeys(fn ($b) => [$b->id => min((float) $b->amount, (float) ($ownReceipts[$b->pos_receipt_id] ?? 0))]);
            // An opening balance owed is the oldest "bill"; one in our favour already counts as paid.
            $pool = (float) ($paid[$ledgerId] ?? 0) - $own->sum() + ($party->opening_type === $settlesOpening ? $opening : -$opening);

            foreach ($partyBills as $bill) {
                $owed = (float) $bill->amount - $own[$bill->id];
                $covered = max(0, min($owed, $pool));
                $pool -= $covered;
                $due = round($owed - $covered, 2);

                if ($due > self::TOLERANCE) {
                    $bill->setRelation('mainLedger', $party);
                    $open->push(['bill' => $bill, 'party' => $party, 'due' => $due]);
                }
            }
        }

        return $open->sortBy(fn ($row) => $row['bill']->voucher_date->format('Ymd').str_pad((string) $row['bill']->id, 10, '0', STR_PAD_LEFT))
            ->take($limit)->values();
    }

    /**
     * A sale bill's lines for a sales order: its products at the discounted rate, plus any mould charge and freight.
     * Same arithmetic as App\Support\QuotationTotals, so the bill total matches the order.
     */
    public static function linesForOrder(SalesOrder $order): array
    {
        $keep = 1 - (float) $order->discount_percent / 100;
        $rows = [];

        foreach ($order->items()->with('product:id,hsn_code')->get() as $item) {
            $rows[] = [
                'product_id' => $item->product_id,
                'product_title' => $item->description,
                'product_meta' => $item->product_code,
                'description' => $item->description,
                'hsn_code' => $item->product?->hsn_code,
                'quantity' => (int) $item->quantity,
                'unit' => $item->unit,
                'rate' => round((float) $item->rate * $keep, 3),
            ];
        }

        if ((float) $order->mould_total > 0) {
            $rows[] = ['description' => 'Mould charges', 'quantity' => 1, 'unit' => 'nos', 'rate' => (float) $order->mould_total];
        }
        if ((float) $order->freight_amount > 0) {
            $rows[] = ['description' => 'Freight', 'quantity' => 1, 'unit' => 'nos', 'rate' => (float) $order->freight_amount];
        }

        return $rows;
    }
}
