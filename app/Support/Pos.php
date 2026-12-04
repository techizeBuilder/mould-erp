<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\Ledger;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\StockItem;
use App\Models\User;
use App\Models\Voucher;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Point of sale: a direct bill to an existing or new customer, or a bill for an order whose production is complete.
 * Each POS bill is a Sale Bill in Accounts (customer Dr; Sales and GST Cr), its products leave finished stock, and
 * when paid at the counter a Money Received entry settles it. A pending bill stays owed on the customer's account.
 */
class Pos
{
    /** Below this, a difference is rounding, not money still to bill. */
    protected const TOLERANCE = 0.5;

    /**
     * Approved orders whose production is complete (every job completed) and that are not fully billed yet.
     *
     * @return Collection<int, array{order: SalesOrder, billed: float, remaining: float}>
     */
    public static function readyOrders(?int $customerId = null): Collection
    {
        return SalesOrder::with('customer:id,code,company_name,phone,state,gstin,city')
            ->where('status', 'approved')
            ->when($customerId, fn ($q) => $q->where('customer_id', $customerId))
            ->whereHas('productionJobs')
            ->whereDoesntHave('productionJobs', fn ($q) => $q->whereIn('status', ['queued', 'in_production']))
            ->whereHas('productionJobs', fn ($q) => $q->where('status', 'completed'))
            ->withSum(['bills as billed' => fn ($q) => $q->where('type', 'sales')], 'amount')
            ->orderBy('order_date')->orderBy('id')->get()
            ->map(fn (SalesOrder $o) => ['order' => $o, 'billed' => round((float) $o->billed, 2), 'remaining' => round((float) $o->total - (float) $o->billed, 2)])
            ->filter(fn ($r) => $r['remaining'] > self::TOLERANCE)
            ->values();
    }

    /**
     * How much a bill line takes out of stock. Finished stock is counted in the same units orders, production and
     * packing use (an order's quantity is what production makes and QC passes), so the line's quantity as it is.
     */
    public static function pieces(Product $product, float $qty, string $unit): float
    {
        return $qty;
    }

    /**
     * Makes a POS bill.
     *
     * @param  array{customer_id:?int, customer:?array, sales_order_id:?int, voucher_date:string, reference:?string, narration:?string,
     *               gst_rate:float, is_interstate:bool, items:array, payment:string, payment_mode:?string, money_ledger_id:?int,
     *               dispatch?:array}  $data  dispatch.enabled makes the gate pass with the bill
     */
    public static function bill(array $data, User $by): Voucher
    {
        return DB::transaction(function () use ($data, $by) {
            // The customer: picked, or added here.
            if (! empty($data['customer_id'])) {
                $customer = Customer::findOrFail($data['customer_id']);
            } else {
                $c = $data['customer'] ?? [];
                $customer = new Customer([
                    'company_name' => trim($c['company_name']), 'phone' => trim($c['phone']), 'contact_person' => $c['contact_person'] ?? null,
                    'gstin' => ! empty($c['gstin']) ? strtoupper($c['gstin']) : null, 'state' => $c['state'] ?? null, 'city' => $c['city'] ?? null,
                    'address' => $c['address'] ?? null, 'status' => 'active', 'remarks' => 'Added at POS',
                ]);
                $customer->created_by = $by->id;
                $customer->save();
            }
            $party = Ledger::syncCustomer($customer);

            $order = ! empty($data['sales_order_id']) ? SalesOrder::where('status', 'approved')->where('customer_id', $customer->id)->find($data['sales_order_id']) : null;
            if (! empty($data['sales_order_id']) && ! $order) {
                throw new DomainException('That order is not an approved order of this customer.');
            }

            // Bill lines.
            $products = Product::whereIn('id', array_filter(array_column($data['items'], 'product_id')))->get()->keyBy('id');
            $items = [];
            foreach (array_values($data['items']) as $i => $row) {
                $product = ! empty($row['product_id']) ? $products->get((int) $row['product_id']) : null;
                $qty = round((float) $row['quantity'], 3);
                $rate = round((float) $row['rate'], 3);
                $items[] = [
                    'product_id' => $product?->id, 'product_code' => $product?->code,
                    'description' => trim($row['description'] ?? '') ?: ($product?->name ?? 'Item'),
                    'hsn_code' => ($row['hsn_code'] ?? null) ?: $product?->hsn_code,
                    'quantity' => $qty, 'unit' => $row['unit'] ?? 'pcs', 'rate' => $rate,
                    'amount' => QuotationTotals::lineAmount($qty, $rate), 'sort' => $i,
                ];
            }
            $taxable = round(array_sum(array_column($items, 'amount')), 2);
            if ($taxable <= 0) {
                throw new DomainException('The bill comes to ₹0. Enter a quantity and rate for at least one item.');
            }

            $voucher = new Voucher([
                'voucher_date' => $data['voucher_date'], 'reference' => $data['reference'] ?? null,
                'narration' => trim('POS bill'.($order ? " for order {$order->code}" : '').(($data['narration'] ?? '') ? ' — '.$data['narration'] : '')),
                'main_ledger_id' => $party->id, 'counter_ledger_id' => Ledger::system('sales')->id,
                'taxable_amount' => $taxable, 'gst_rate' => $data['gst_rate'], 'is_interstate' => (bool) $data['is_interstate'],
                'bill_for' => array_filter(array_column($items, 'product_id')) ? 'products' : 'other',
            ]);
            $voucher->type = 'sales';
            $voucher->source = 'pos';
            $voucher->pos_payment = $data['payment'] === 'paid' ? 'paid' : 'pending';
            $voucher->sales_order_id = $order?->id;
            $voucher->created_by = $by->id;
            $gst = collect(['cgst', 'sgst', 'igst'])->mapWithKeys(fn ($part) => [$part => Ledger::system("output_{$part}")->id])->all();
            $voucher->post(VoucherLines::sale($party->id, $voucher->counter_ledger_id, $taxable, $data['gst_rate'], (bool) $data['is_interstate'], $gst));
            $voucher->items()->createMany($items);

            // The products leave finished stock (refused if there isn't enough packed stock).
            foreach ($items as $item) {
                if (! $item['product_id']) {
                    continue;
                }
                $product = $products[$item['product_id']];
                Stock::move(StockItem::forProduct($product), 'dispatch', self::pieces($product, $item['quantity'], $item['unit']), $by, [
                    'moved_on' => $voucher->voucher_date, 'sales_order_id' => $order?->id, 'reference' => $voucher->code,
                    'note' => "POS bill {$voucher->code} to {$customer->company_name}",
                ]);
            }

            // Paid at the counter: money received into cash / bank against this bill.
            if ($voucher->pos_payment === 'paid') {
                $money = Ledger::whereIn('ledger_group', Ledger::CASH_GROUPS)->where('status', 'active')->find($data['money_ledger_id'] ?? 0)
                    ?? Ledger::system('cash');
                $receipt = new Voucher([
                    'voucher_date' => $voucher->voucher_date, 'reference' => $voucher->code,
                    'narration' => "Paid at POS against bill {$voucher->code}", 'main_ledger_id' => $money->id, 'counter_ledger_id' => $party->id,
                    'payment_mode' => array_key_exists((string) ($data['payment_mode'] ?? ''), Voucher::PAYMENT_MODES) ? $data['payment_mode'] : 'cash',
                ]);
                $receipt->type = 'receipt';
                $receipt->source = 'pos';
                $receipt->created_by = $by->id;
                $receipt->post(VoucherLines::simple($money->id, $party->id, $voucher->amount));
                $voucher->forceFill(['pos_receipt_id' => $receipt->id])->save();
            }

            // Goods leaving now: dispatch details and the gate pass.
            if (! empty($data['dispatch']['enabled'])) {
                self::saveDispatch($voucher, $data['dispatch'], $by, $customer);
            }

            return $voucher;
        });
    }

    /**
     * Makes (or, while the goods are still inside, changes) a bill's dispatch details and gate pass.
     * Packages left blank are counted from each product's pieces per pack.
     */
    public static function saveDispatch(Voucher $bill, array $data, User $by, ?Customer $customer = null): Dispatch
    {
        $dispatch = $bill->dispatch()->first() ?? new Dispatch;
        if ($dispatch->exists && $dispatch->status !== 'ready') {
            throw new DomainException("Gate pass {$dispatch->code} is {$dispatch->statusLabel()}; it can no longer be changed.");
        }

        $customer ??= $bill->mainLedger?->customer;
        $dispatch->fillDetails($data);
        $dispatch->packages ??= Dispatch::packagesFor($bill->items()->with('product')->get());
        $dispatch->ship_to = trim((string) $dispatch->ship_to)
            ?: ($customer ? collect([$customer->deliveryAddress(), $customer->city, $customer->state])->filter()->unique()->join(', ') : null) ?: null;
        if (! $dispatch->exists) {
            $dispatch->voucher_id = $bill->id;
            $dispatch->sales_order_id = $bill->sales_order_id;
            $dispatch->customer_id = $customer?->id;
            $dispatch->status = 'ready';
            $dispatch->created_by = $by->id;
        }
        $dispatch->save();

        return $dispatch;
    }

    /** The gate lets the goods out: once only. */
    public static function exitGate(Dispatch $dispatch, User $by, ?string $note = null): void
    {
        DB::transaction(function () use ($dispatch, $by, $note) {
            $fresh = Dispatch::lockForUpdate()->findOrFail($dispatch->id);
            if ($fresh->status === 'exited') {
                throw new DomainException("Gate pass {$fresh->code} was already used: the goods left on {$fresh->exited_at->format('d M Y, h:i A')}.");
            }
            if ($fresh->status !== 'ready') {
                throw new DomainException("Gate pass {$fresh->code} is cancelled. Do not let these goods out.");
            }
            $fresh->forceFill(['status' => 'exited', 'exited_at' => now(), 'exited_by' => $by->id, 'exit_note' => $note ?: null])->save();
            $dispatch->setRawAttributes($fresh->getAttributes(), true);
        });
    }

    /** Cancels a POS bill: its products go back into stock and the bill (and the money received at the counter) leave Accounts. */
    public static function cancel(Voucher $bill, User $by): void
    {
        if (! $bill->isPos() || $bill->type !== 'sales') {
            throw new DomainException('Only POS bills can be cancelled here.');
        }
        $dispatch = $bill->dispatch()->first();
        if ($dispatch?->status === 'exited') {
            throw new DomainException("Bill {$bill->code} cannot be cancelled: its goods left through the gate on {$dispatch->exited_at->format('d M Y, h:i A')} (gate pass {$dispatch->code}). Take the goods back as a sales return instead.");
        }

        DB::transaction(function () use ($bill, $by, $dispatch) {
            $dispatch?->forceFill(['status' => 'cancelled', 'exit_note' => "Bill {$bill->code} cancelled"])->save();
            foreach ($bill->items()->with('product')->get() as $item) {
                if ($item->product) {
                    Stock::move(StockItem::forProduct($item->product), 'sale_return', self::pieces($item->product, (float) $item->quantity, $item->unit), $by, [
                        'moved_on' => today(), 'sales_order_id' => $bill->sales_order_id, 'reference' => $bill->code, 'note' => "POS bill {$bill->code} cancelled",
                    ]);
                }
            }
            $receipt = $bill->posReceipt;
            $bill->delete();
            $receipt?->delete();
        });
    }

    /** Whether a bill is still owed, and how much (customer payments settle their oldest bills first). */
    public static function dues(): Collection
    {
        return BillsDue::unpaidBills('sales', PHP_INT_MAX)->mapWithKeys(fn ($r) => [$r['bill']->id => $r['due']]);
    }
}
