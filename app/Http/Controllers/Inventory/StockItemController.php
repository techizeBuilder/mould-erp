<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\PurchaseRequest;
use App\Models\SalesOrder;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Support\Stock;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Inventory: stock items, their movements, the bulk stock update and sending low stock to Purchase. */
class StockItemController extends Controller
{
    public function index(Request $request)
    {
        $items = $this->filtered($request)
            ->select('stock_items.*')
            ->addSelect(['on_order' => PurchaseRequest::selectRaw('COALESCE(SUM(quantity - received_qty), 0)')
                ->whereColumn('stock_item_id', 'stock_items.id')->whereIn('status', ['open', 'ordered'])])
            ->orderByRaw("CASE kind WHEN 'raw_material' THEN 0 WHEN 'packing' THEN 1 WHEN 'consumable' THEN 2 ELSE 3 END")
            ->orderBy('name')
            ->paginate(50)->withQueryString();

        return view('inventory.items.index', [
            'items' => $items,
            'lowCount' => StockItem::low()->count(),
            'openRequests' => PurchaseRequest::pending()->count(),
        ]);
    }

    public function create()
    {
        return view('inventory.items.form', ['item' => new StockItem(['kind' => 'raw_material', 'unit' => 'kg', 'status' => 'active']), 'products' => $this->products(null)]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $request->validate(['opening_stock' => ['nullable', 'numeric', 'min:0', 'max:999999999']]);

        $item = DB::transaction(function () use ($request, $data) {
            $item = new StockItem($data);
            $item->created_by = $request->user()->id;
            $item->save();
            if ((float) $request->input('opening_stock') > 0) {
                Stock::move($item, 'opening', $request->input('opening_stock'), $request->user(), ['note' => 'Opening stock']);
            }

            return $item;
        });

        return redirect()->route('inventory.items.show', $item)->with('success', "Stock item {$item->code} – {$item->name} added.");
    }

    public function show(StockItem $item)
    {
        return view('inventory.items.show', [
            'item' => $item->load('product:id,code,name,material,weight_grams'),
            'movements' => $item->movements()->with(['salesOrder:id,code', 'purchaseRequest:id,code', 'creator:id,name'])->latest('moved_on')->latest('id')->paginate(30),
            'requests' => $item->purchaseRequests()->pending()->with('salesOrder:id,code')->latest('id')->get(),
        ]);
    }

    public function edit(StockItem $item)
    {
        return view('inventory.items.form', ['item' => $item, 'products' => $this->products($item)]);
    }

    public function update(Request $request, StockItem $item)
    {
        $item->update($this->validated($request, $item));
        Stock::raiseIfLow($item->fresh(), $request->user());

        return redirect()->route('inventory.items.show', $item)->with('success', "Stock item {$item->code} updated.");
    }

    public function destroy(StockItem $item)
    {
        if ($item->movements()->exists() || $item->purchaseRequests()->exists()) {
            return back()->with('error', "{$item->name} has stock entries or purchase requests, so it can't be deleted. Mark it Inactive instead.");
        }

        $item->delete();

        return redirect()->route('inventory.items.index')->with('success', "Stock item {$item->code} deleted.");
    }

    /** Stock in or out for one item. */
    public function moveForm(Request $request, StockItem $item)
    {
        return view('inventory.items.move', [
            'item' => $item,
            'type' => $request->query('type', 'purchase_in'),
            'orders' => SalesOrder::whereIn('status', ['draft', 'pending', 'approved'])->latest('id')->limit(200)->get(['id', 'code', 'customer_id']),
        ]);
    }

    public function move(Request $request, StockItem $item)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(StockMovement::TYPES))],
            'quantity' => ['required', 'numeric', $request->input('type') === 'adjust' ? 'min:0' : 'gt:0', 'max:999999999'],
            'moved_on' => ['required', 'date', 'before_or_equal:today'],
            'sales_order_id' => ['nullable', 'integer', 'exists:sales_orders,id'],
            'reference' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [], ['moved_on' => 'date', 'sales_order_id' => 'sales order']);

        try {
            Stock::move($item, $data['type'], $data['quantity'], $request->user(), collect($data)->only(['moved_on', 'sales_order_id', 'reference', 'note'])->all());
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['quantity' => $e->getMessage()]);
        }

        return redirect()->route('inventory.items.show', $item)->with('success', 'Stock updated: '.StockItem::qty($item->fresh()->quantity).' '.$item->unitLabel().' in hand.');
    }

    /** Bulk update: count every item's stock and set reorder levels on one screen. */
    public function bulkForm(Request $request)
    {
        return view('inventory.items.bulk', [
            'items' => $this->filtered($request)->where('status', 'active')->orderBy('kind')->orderBy('name')->get(),
        ]);
    }

    public function bulkUpdate(Request $request)
    {
        $request->validate([
            'rows' => ['required', 'array'],
            'rows.*.counted' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'rows.*.reorder_level' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'rows.*.reorder_qty' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'moved_on' => ['required', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [], ['rows.*.counted' => 'counted stock', 'rows.*.reorder_level' => 'reorder level', 'rows.*.reorder_qty' => 'reorder quantity']);

        $counted = $levels = 0;
        DB::transaction(function () use ($request, &$counted, &$levels) {
            $items = StockItem::whereIn('id', array_keys($request->input('rows')))->get()->keyBy('id');

            foreach ($request->input('rows') as $id => $row) {
                $item = $items->get((int) $id);
                if (! $item) {
                    continue;
                }

                $level = ($row['reorder_level'] ?? '') === '' ? (float) $item->reorder_level : round((float) $row['reorder_level'], 3);
                $reorder = ($row['reorder_qty'] ?? '') === '' ? (float) $item->reorder_qty : round((float) $row['reorder_qty'], 3);
                if ($level !== (float) $item->reorder_level || $reorder !== (float) $item->reorder_qty) {
                    $item->forceFill(['reorder_level' => $level, 'reorder_qty' => $reorder])->save();
                    $levels++;
                }

                if (($row['counted'] ?? '') !== '' && round((float) $row['counted'], 3) !== round((float) $item->quantity, 3)) {
                    Stock::move($item, 'adjust', $row['counted'], $request->user(), ['moved_on' => $request->input('moved_on'), 'note' => $request->input('note') ?: 'Bulk stock count']);
                    $counted++;
                }

                Stock::raiseIfLow($item->fresh(), $request->user());
            }
        });

        return redirect()->route('inventory.items.index')->with('success', "Bulk update saved: {$counted} stock {$this->plural($counted, 'count')} changed, {$levels} reorder {$this->plural($levels, 'setting')} changed.");
    }

    /** Selected items (usually low stock) go to Purchase as requests for their suggested quantity. */
    public function sendToPurchase(Request $request)
    {
        $request->validate([
            'ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer'],
            'qty' => ['nullable', 'array'], 'qty.*' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
        ], ['ids.required' => 'Tick the items to send to Purchase.', 'qty.*.gt' => 'Quantity must be more than 0.', 'qty.*.numeric' => 'Enter a number.']);

        $given = collect($request->input('qty', []))->filter(fn ($v) => $v !== null && $v !== '');
        $toSend = collect();
        $skipped = [];
        foreach (StockItem::whereIn('id', $request->input('ids'))->orderBy('name')->get() as $item) {
            if (! $item->isBought()) {
                $skipped[] = "{$item->name} (made in the factory, not bought)";

                continue;
            }
            if (PurchaseRequest::where('stock_item_id', $item->id)->pending()->exists()) {
                $skipped[] = "{$item->name} (already with Purchase)";

                continue;
            }
            $toSend->push($item);
        }

        // No reorder quantity to go by: ask how much to buy rather than skipping the item.
        if ($toSend->contains(fn ($item) => ! $given->has($item->id) && $item->suggestedOrderQty() <= 0)) {
            return view('inventory.items.send-to-purchase', [
                'items' => $toSend, 'skipped' => $skipped, 'given' => $given, 'filters' => $request->only(['low', 'kind', 'q']),
            ]);
        }

        $made = collect();
        foreach ($toSend as $item) {
            $qty = round((float) ($given[$item->id] ?? $item->suggestedOrderQty()), 3);

            $pr = new PurchaseRequest(['stock_item_id' => $item->id, 'quantity' => $qty, 'reason' => $item->isLow() ? 'low_stock' : 'manual',
                'note' => 'Sent from Inventory; stock '.StockItem::qty($item->quantity).' '.$item->unitLabel().'.']);
            $pr->status = 'open';
            $pr->created_by = $request->user()->id;
            $pr->save();
            $made->push($pr);
        }

        return redirect()->route('inventory.items.index', $request->only(['low', 'kind', 'q']))
            ->with($made->isNotEmpty() ? 'success' : 'error', $made->isNotEmpty() ? 'Sent to Purchase: '.$made->pluck('code')->join(', ').'.' : 'Nothing was sent to Purchase.')
            ->with('warning', $skipped ? 'Skipped: '.implode('; ', $skipped).'.' : null);
    }

    protected function filtered(Request $request)
    {
        return StockItem::query()
            ->when($request->filled('kind'), fn ($q) => $q->where('kind', $request->kind))
            ->when($request->boolean('low'), fn ($q) => $q->low())
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->q.'%';
                $q->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('code', 'like', $term)->orWhere('material', 'like', $term));
            });
    }

    protected function validated(Request $request, ?StockItem $item = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'kind' => ['required', Rule::in(array_keys(StockItem::KINDS))],
            'material' => ['nullable', Rule::requiredIf($request->input('kind') === 'raw_material'), Rule::in(Product::MATERIALS)],
            'product_id' => [Rule::requiredIf($request->input('kind') === 'finished'), 'nullable', 'integer', 'exists:products,id', Rule::unique('stock_items', 'product_id')->ignore($item?->id)],
            'unit' => ['required', Rule::in(array_keys(StockItem::UNITS))],
            'reorder_level' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'reorder_qty' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'status' => ['required', Rule::in(array_keys(StockItem::STATUSES))],
            'remarks' => ['nullable', 'string', 'max:500'],
        ], [
            'material.required' => 'Pick the material: products made of it use this raw material.',
            'product_id.required' => 'Pick the product these finished goods are.',
            'product_id.unique' => 'That product already has a stock item.',
        ], ['product_id' => 'product']);

        $data['material'] = $data['kind'] === 'raw_material' ? $data['material'] : null;
        $data['product_id'] = $data['kind'] === 'finished' ? $data['product_id'] : null;
        $data['reorder_level'] = $data['reorder_level'] ?? 0;
        $data['reorder_qty'] = $data['reorder_qty'] ?? 0;

        return $data;
    }

    protected function products(?StockItem $item)
    {
        return Product::where('status', 'active')->orWhere('id', $item?->product_id)->orderBy('code')->get(['id', 'code', 'name']);
    }

    protected function plural(int $n, string $word): string
    {
        return $n === 1 ? $word : $word.'s';
    }
}
