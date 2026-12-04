<?php

namespace App\Support;

use App\Models\PurchaseRequest;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\User;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Every change to stock goes through here: it records the movement, keeps the item's on-hand quantity,
 * never lets stock go below zero, and raises a purchase request when an item drops to its reorder level.
 */
class Stock
{
    /**
     * $quantity is how much moves: for an "adjust" it is the new counted quantity; otherwise a positive amount,
     * which an out-type (issue, dispatch) takes away.
     */
    public static function move(StockItem $item, string $type, float|string $quantity, ?User $by = null, array $attributes = []): StockMovement
    {
        if (! array_key_exists($type, StockMovement::TYPES)) {
            throw new DomainException("Unknown stock movement \"$type\".");
        }

        return DB::transaction(function () use ($item, $type, $quantity, $by, $attributes) {
            $item = StockItem::lockForUpdate()->findOrFail($item->id);
            $before = round((float) $item->quantity, 3);
            $quantity = round((float) $quantity, 3);

            $change = match (true) {
                $type === 'adjust' => round($quantity - $before, 3),
                StockMovement::TYPES[$type][1] < 0 => -abs($quantity),
                default => abs($quantity),
            };

            if ($type === 'adjust' && $quantity < 0) {
                throw new DomainException("Stock of {$item->name} can't be counted below zero.");
            }
            if ($before + $change < -0.0005) {
                throw new DomainException("Only ".StockItem::qty($before)." {$item->unitLabel()} of {$item->name} in stock; can't take out ".StockItem::qty(abs($change)).'.');
            }

            $item->quantity = round($before + $change, 3);
            $item->save();

            $movement = new StockMovement($attributes + ['moved_on' => today()]);
            $movement->stock_item_id = $item->id;
            $movement->type = $type;
            $movement->quantity = $change;
            $movement->balance_after = $item->quantity;
            $movement->created_by = $by?->id;
            $movement->save();

            if ($change < 0) {
                self::raiseIfLow($item, $by);
            }

            return $movement;
        });
    }

    /**
     * When an item is at or below its reorder level, asks Purchase to buy it — unless what is already on order
     * would bring it back up. Returns the new request, if one was raised.
     */
    public static function raiseIfLow(StockItem $item, ?User $by = null): ?PurchaseRequest
    {
        if (! $item->isLow() || ! $item->isBought()) {
            return null; // finished goods are made, not bought (unless it is a trading product)
        }

        $coming = PurchaseRequest::where('stock_item_id', $item->id)->pending()->get()->sum(fn (PurchaseRequest $r) => $r->outstanding());
        if ((float) $item->quantity + $coming > (float) $item->reorder_level) {
            return null;
        }

        $qty = $item->suggestedOrderQty() ?: (float) $item->reorder_level;
        if ($qty <= 0) {
            return null;
        }

        $request = new PurchaseRequest([
            'stock_item_id' => $item->id,
            'quantity' => $qty,
            'reason' => 'low_stock',
            'note' => 'Stock '.StockItem::qty($item->quantity).' '.$item->unitLabel().' is at or below the reorder level of '.StockItem::qty($item->reorder_level).'.',
        ]);
        $request->status = 'open';
        $request->created_by = $by?->id;
        $request->save();

        return $request;
    }

    /** Day-to-day date for a movement form, defaulting to today. */
    public static function date(?string $date): Carbon
    {
        return $date ? Carbon::parse($date) : today();
    }
}
