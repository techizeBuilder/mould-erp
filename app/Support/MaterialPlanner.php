<?php

namespace App\Support;

use App\Models\PurchaseRequest;
use App\Models\SalesOrder;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What a sales order needs from stock, and what has to be bought for it.
 *
 * Each product line is served first from finished goods not already promised to other live orders; whatever has
 * to be made needs raw material = pieces × the product's weight (g) ÷ 1000 kg of the product's material (Product
 * Master). That raw material is checked against stock plus what is already on order, less what other live orders
 * need; any shortfall becomes a purchase request tagged with the order.
 */
class MaterialPlanner
{
    /** Orders that still count on stock. */
    public const LIVE = ['draft', 'pending', 'approved'];

    /**
     * @return array{lines: list<array>, materials: list<array>, warnings: list<string>}
     */
    public static function plan(SalesOrder $order): array
    {
        $order->loadMissing('items.product');
        $lines = [];
        $needs = [];          // raw stock_item_id => kg
        $warnings = [];
        $usedFree = [];       // finished item id => pieces already given to earlier lines of this order
        $buys = [];           // finished item id => pieces to buy ready-made (trading products)
        $materials = [];

        foreach ($order->items as $line) {
            $product = $line->product;
            if (! $product) {
                $warnings[] = "{$line->product_code} is no longer in Product Master, so its stock can't be checked.";

                continue;
            }

            $finished = StockItem::forProduct($product);
            $dispatched = self::outFor($order->id, $finished->id, 'dispatch');
            $outstanding = max(0, (int) $line->quantity - $dispatched);
            $free = max(0, (float) $finished->quantity - self::finishedPromisedElsewhere($order, $product->id)) - ($usedFree[$finished->id] ?? 0);
            $fromStock = (int) min($outstanding, max(0, floor($free)));
            $usedFree[$finished->id] = ($usedFree[$finished->id] ?? 0) + $fromStock;
            $toMake = $outstanding - $fromStock;

            // Trading products are bought ready-made: the shortfall goes to Purchase as the product itself.
            if ($finished->isBought()) {
                if ($toMake > 0) {
                    $buys[$finished->id] = ($buys[$finished->id] ?? 0) + $toMake;
                }
                $lines[] = [
                    'item' => $line, 'product' => $product, 'finished' => $finished, 'ordered' => (int) $line->quantity, 'dispatched' => $dispatched,
                    'from_stock' => $fromStock, 'to_make' => 0, 'to_buy' => $toMake, 'raw' => null, 'raw_kg' => 0.0,
                ];

                continue;
            }

            $raw = StockItem::rawFor($product->material);
            $kg = $toMake && $product->weight_grams ? round($toMake * (float) $product->weight_grams / 1000, 3) : 0.0;

            if ($toMake && ! $product->weight_grams) {
                $warnings[] = "{$product->code} has no weight in Product Master, so the raw material for it can't be worked out.";
            }
            if ($toMake && ! $raw) {
                $warnings[] = "{$product->code} is made of \"".($product->material ?: '—').'", which has no raw material item in Inventory.';
            }
            if ($raw && $kg > 0) {
                $needs[$raw->id] = ($needs[$raw->id] ?? 0) + $kg;
            }

            $lines[] = [
                'item' => $line, 'product' => $product, 'finished' => $finished, 'ordered' => (int) $line->quantity, 'dispatched' => $dispatched,
                'from_stock' => $fromStock, 'to_make' => $toMake, 'to_buy' => 0, 'raw' => $raw, 'raw_kg' => $kg,
            ];
        }

        // Ready-made goods: free stock was already used above, so only what is on order (beyond what other
        // orders are waiting for) can cover the rest.
        foreach ($buys as $finishedId => $pieces) {
            $item = StockItem::find($finishedId);
            $incoming = PurchaseRequest::where('stock_item_id', $finishedId)->pending()
                ->where(fn ($q) => $q->whereNull('sales_order_id')->orWhere('sales_order_id', '!=', $order->id)->orWhere('status', 'ordered'))
                ->get()->sum(fn (PurchaseRequest $r) => $r->outstanding());
            $elsewhere = self::finishedPromisedElsewhere($order, $item->product_id);
            $othersShort = max(0, $elsewhere - (float) $item->quantity);
            $available = max(0, round($incoming - $othersShort, 3));

            $materials[] = [
                'item' => $item, 'bought' => true, 'required' => (float) $pieces, 'issued' => 0.0, 'need' => (float) $pieces,
                'on_hand' => (float) $item->quantity, 'incoming' => round($incoming, 3), 'promised' => round($elsewhere, 3), 'available' => $available,
                'shortage' => max(0, round($pieces - $available, 3)),
            ];
        }

        foreach ($needs as $rawId => $kg) {
            $raw = StockItem::find($rawId);
            $issued = self::outFor($order->id, $rawId, 'issue');
            $need = max(0, round($kg - $issued, 3));
            $incoming = PurchaseRequest::where('stock_item_id', $rawId)->pending()
                ->where(fn ($q) => $q->whereNull('sales_order_id')->orWhere('sales_order_id', '!=', $order->id)->orWhere('status', 'ordered'))
                ->get()->sum(fn (PurchaseRequest $r) => $r->outstanding());
            $elsewhere = self::rawPromisedElsewhere($order, $rawId);
            $available = max(0, round((float) $raw->quantity + $incoming - $elsewhere, 3));

            $materials[] = [
                'item' => $raw, 'required' => round($kg, 3), 'issued' => $issued, 'need' => $need, 'on_hand' => (float) $raw->quantity,
                'incoming' => round($incoming, 3), 'promised' => round($elsewhere, 3), 'available' => $available,
                'shortage' => max(0, round($need - $available, 3)),
            ];
        }

        return ['lines' => $lines, 'materials' => $materials, 'warnings' => $warnings];
    }

    /**
     * Re-plans the order: records what raw material it needs, withdraws the requests it raised earlier that
     * nobody has ordered yet, and raises new ones for any shortfall. Returns the plan plus the new requests.
     */
    public static function sync(SalesOrder $order, ?User $by = null): array
    {
        return DB::transaction(function () use ($order, $by) {
            self::release($order);
            if (! in_array($order->status, self::LIVE, true)) {
                return ['lines' => [], 'materials' => [], 'warnings' => [], 'requests' => collect()];
            }

            $plan = self::plan($order->fresh());
            $requests = collect();

            foreach ($plan['materials'] as $m) {
                $unit = $m['item']->unitLabel();
                if ($m['required'] > 0 && empty($m['bought'])) {
                    DB::table('sales_order_materials')->insert(['sales_order_id' => $order->id, 'stock_item_id' => $m['item']->id, 'required_qty' => $m['required']]);
                }

                if ($m['shortage'] > 0) {
                    $request = new PurchaseRequest([
                        'stock_item_id' => $m['item']->id,
                        'quantity' => $m['shortage'],
                        'reason' => 'sales_order',
                        'sales_order_id' => $order->id,
                        'note' => empty($m['bought'])
                            ? "Sales order {$order->code} needs ".StockItem::qty($m['need'])." {$unit}; only ".StockItem::qty($m['available'])." {$unit} free (stock + on order − other orders)."
                            : "Sales order {$order->code} needs ".StockItem::qty($m['need'])." {$unit} more than free stock (bought ready-made); only ".StockItem::qty($m['available'])." {$unit} free on order.",
                    ]);
                    $request->status = 'open';
                    $request->created_by = $by?->id;
                    $request->save();
                    $requests->push($request);
                }
            }

            return $plan + ['requests' => $requests];
        });
    }

    /** The order no longer needs stock (cancelled, deleted or being re-planned). */
    public static function release(SalesOrder $order): void
    {
        DB::table('sales_order_materials')->where('sales_order_id', $order->id)->delete();
        PurchaseRequest::where('sales_order_id', $order->id)->where('status', 'open')->update(['status' => 'cancelled', 'updated_at' => now()]);
    }

    /** Pieces / kg already taken out of stock against an order. */
    protected static function outFor(int $orderId, int $itemId, string $type): float
    {
        return round(-(float) StockMovement::where('sales_order_id', $orderId)->where('stock_item_id', $itemId)->where('type', $type)->sum('quantity'), 3);
    }

    /** Finished pieces of a product other live orders still have to be sent. */
    protected static function finishedPromisedElsewhere(SalesOrder $order, int $productId): float
    {
        $others = SalesOrder::whereIn('status', self::LIVE)->whereKeyNot($order->id)
            ->whereHas('items', fn ($q) => $q->where('product_id', $productId))->pluck('id');
        if ($others->isEmpty()) {
            return 0;
        }

        $ordered = (float) DB::table('sales_order_items')->whereIn('sales_order_id', $others)->where('product_id', $productId)->sum('quantity');
        $finishedId = StockItem::where('product_id', $productId)->value('id');
        $sent = $finishedId ? -(float) StockMovement::whereIn('sales_order_id', $others)->where('stock_item_id', $finishedId)->where('type', 'dispatch')->sum('quantity') : 0;

        return max(0, $ordered - $sent);
    }

    /** Raw material other live orders still need (what they were planned to need, less what was issued to them). */
    protected static function rawPromisedElsewhere(SalesOrder $order, int $rawId): float
    {
        $rows = DB::table('sales_order_materials')
            ->join('sales_orders', 'sales_orders.id', '=', 'sales_order_materials.sales_order_id')
            ->whereIn('sales_orders.status', self::LIVE)
            ->where('sales_order_materials.sales_order_id', '!=', $order->id)
            ->where('sales_order_materials.stock_item_id', $rawId)
            ->get(['sales_order_materials.sales_order_id', 'sales_order_materials.required_qty']);

        return round($rows->sum(fn ($r) => max(0, (float) $r->required_qty - self::outFor((int) $r->sales_order_id, $rawId, 'issue'))), 3);
    }

    /** One-line summary for a flash message. */
    public static function summary(Collection $requests): ?string
    {
        if ($requests->isEmpty()) {
            return null;
        }

        return 'Stock is short — sent to Purchase: '.$requests->map(fn (PurchaseRequest $r) => "{$r->code} (".StockItem::qty($r->quantity).' '.$r->item->unitLabel().' '.$r->item->name.')')->join(', ').'.';
    }
}
