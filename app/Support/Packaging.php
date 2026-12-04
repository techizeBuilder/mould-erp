<?php

namespace App\Support;

use App\Models\Packing;
use App\Models\Product;
use App\Models\QualityCheck;
use App\Models\StockItem;
use App\Models\User;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * After Quality Check: approved pieces are packed (packing material comes out of Inventory), stored at a place,
 * and only then go into finished-goods stock.
 */
class Packaging
{
    /** Kinds of stock item that can be used to pack. */
    public const MATERIAL_KINDS = ['packing', 'consumable'];

    /** QC lots of a product with approved pieces still to pack, oldest first; optionally only one order's (0 = for stock). */
    public static function lots(int $productId, ?int $salesOrderId = null): Collection
    {
        return QualityCheck::waitingForPacking()->where('product_id', $productId)
            ->with('entry.job:id,sales_order_id')
            ->orderBy('checked_on')->orderBy('id')->get()
            ->when($salesOrderId !== null, fn ($lots) => $lots->filter(fn ($qc) => (int) ($qc->entry?->job?->sales_order_id ?? 0) === $salesOrderId))
            ->values();
    }

    /**
     * Packs $data['quantity'] approved pieces of a product: takes them from its QC lots (oldest first), takes the
     * packing material out of stock, and puts the pieces into finished stock, noting where they are stored.
     *
     * @param  array{product_id:int, quantity:int, sales_order_id:?int, packs:?int, pieces_per_pack:?int, storage_place:string, packed_on:?string, remarks:?string, materials:array<int, array{item:int, qty:float}>}  $data
     */
    public static function pack(array $data, ?User $by): Packing
    {
        return DB::transaction(function () use ($data, $by) {
            $product = Product::findOrFail($data['product_id']);
            $qty = (int) $data['quantity'];
            if ($qty <= 0) {
                throw new DomainException('Enter how many pieces were packed.');
            }

            $lots = self::lots($product->id, $data['sales_order_id'] ?? null);
            $lots = QualityCheck::whereIn('id', $lots->pluck('id'))->lockForUpdate()->orderBy('checked_on')->orderBy('id')->get()->load('entry.job');
            $available = $lots->sum(fn (QualityCheck $qc) => $qc->toPack());
            if ($qty > $available) {
                throw new DomainException('Only '.number_format($available)." approved pieces of {$product->name} are waiting to be packed".(isset($data['sales_order_id']) ? ' for that order' : '').'.');
            }

            // Which lots the pieces come from, oldest first.
            $take = [];
            $left = $qty;
            foreach ($lots as $qc) {
                if ($left <= 0) {
                    break;
                }
                $n = min($left, $qc->toPack());
                if ($n > 0) {
                    $take[] = [$qc, $n];
                    $left -= $n;
                }
            }
            $orders = collect($take)->map(fn ($t) => $t[0]->entry?->job?->sales_order_id)->unique();

            $packing = new Packing([
                'packed_on' => $data['packed_on'] ?? today()->toDateString(), 'product_id' => $product->id, 'product_type' => $product->product_type,
                'quantity' => $qty, 'packs' => $data['packs'] ?? null, 'pieces_per_pack' => $data['pieces_per_pack'] ?? null,
                'storage_place' => trim($data['storage_place']), 'sales_order_id' => $orders->count() === 1 ? $orders->first() : null,
                'remarks' => $data['remarks'] ?? null,
            ]);
            $packing->created_by = $by?->id;
            $packing->save();

            foreach ($take as [$qc, $n]) {
                $packing->lots()->create(['quality_check_id' => $qc->id, 'quantity' => $n]);
                $qc->increment('packed_qty', $n);
            }

            $ref = ['moved_on' => $packing->packed_on, 'sales_order_id' => $packing->sales_order_id, 'reference' => $packing->code()];

            // Packing material used comes out of Inventory (the same item twice is added up).
            $materials = [];
            foreach ((array) ($data['materials'] ?? []) as $line) {
                $itemId = (int) ($line['item'] ?? 0);
                $q = round((float) ($line['qty'] ?? 0), 3);
                if ($itemId && $q > 0) {
                    $materials[$itemId] = ($materials[$itemId] ?? 0) + $q;
                } elseif ($q > 0) {
                    throw new DomainException('Pick the packing material for each quantity entered.');
                }
            }
            $items = StockItem::whereIn('id', array_keys($materials))->whereIn('kind', self::MATERIAL_KINDS)->get()->keyBy('id');
            if ($items->count() !== count($materials)) {
                throw new DomainException('A packing material picked is not in Inventory.');
            }
            foreach ($materials as $itemId => $q) {
                Stock::move($items[$itemId], 'packing_used', $q, $by, $ref + ['note' => 'Used to pack '.number_format($qty)." pcs of {$product->name}"]);
                $packing->materials()->create(['stock_item_id' => $itemId, 'quantity' => $q]);
            }

            // The packed pieces go into finished stock.
            $movement = Stock::move(StockItem::forProduct($product), 'production_in', $qty, $by, $ref + [
                'note' => 'Packed'.($packing->packs ? ': '.number_format($packing->packs).' packs'.($packing->pieces_per_pack ? ' × '.number_format($packing->pieces_per_pack).' pcs' : '') : '')
                    .'; stored at '.$packing->storage_place,
            ]);
            $packing->forceFill(['stock_movement_id' => $movement->id])->save();

            return $packing;
        });
    }

    /** Undoes a packing: the pieces leave finished stock and wait for packing again; the packing material goes back. */
    public static function undo(Packing $packing, ?User $by): void
    {
        DB::transaction(function () use ($packing, $by) {
            $packing->load('lots.qualityCheck', 'materials.item', 'product');
            $ref = ['moved_on' => today(), 'sales_order_id' => $packing->sales_order_id, 'reference' => $packing->code()];

            Stock::move(StockItem::forProduct($packing->product), 'unpacked', $packing->quantity, $by, $ref + ['note' => 'Packing undone']);
            foreach ($packing->materials as $m) {
                Stock::move($m->item, 'packing_return', $m->quantity, $by, $ref + ['note' => 'Packing undone']);
            }
            foreach ($packing->lots as $lot) {
                $lot->qualityCheck?->forceFill(['packed_qty' => max(0, $lot->qualityCheck->packed_qty - $lot->quantity)])->save();
            }
            $packing->delete();
        });
    }

    /** Places used before, most used first, for the storage place suggestions. */
    public static function places(): Collection
    {
        return Packing::selectRaw('storage_place, count(*) as n')->groupBy('storage_place')->orderByDesc('n')->limit(50)->pluck('storage_place');
    }

    public static function date(?string $value): Carbon
    {
        try {
            $d = $value ? Carbon::parse($value)->startOfDay() : today();
        } catch (\Throwable) {
            $d = today();
        }

        return $d->greaterThan(today()) ? today() : $d;
    }
}
