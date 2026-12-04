<?php

namespace App\Http\Controllers\Purchase;

use App\Http\Controllers\Controller;
use App\Models\Ledger;
use App\Models\PurchaseRequest;
use App\Models\StockItem;
use App\Support\Stock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Purchase: what Inventory and Sales need bought. Requests are ordered from a supplier (one by one or in bulk),
 * received into stock (in part or in full), or cancelled.
 */
class PurchaseRequestController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status', 'pending');

        $requests = PurchaseRequest::with(['item', 'salesOrder:id,code', 'supplier:id,name'])
            ->when($status === 'pending', fn ($q) => $q->pending())
            ->when(array_key_exists($status, PurchaseRequest::STATUSES), fn ($q) => $q->where('status', $status))
            ->when($request->filled('reason'), fn ($q) => $q->where('reason', $request->reason))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($q) => $q->where('code', 'like', "%{$request->q}%")->orWhereHas('item', fn ($i) => $i->where('name', 'like', "%{$request->q}%"))))
            ->orderByRaw("CASE status WHEN 'open' THEN 0 WHEN 'ordered' THEN 1 ELSE 2 END")
            ->latest('id')
            ->paginate(50)->withQueryString();

        return view('purchase.requests.index', [
            'requests' => $requests,
            'status' => $status,
            'counts' => PurchaseRequest::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'suppliers' => $this->suppliers(),
            'lowItems' => StockItem::low()->buyable()
                ->whereDoesntHave('purchaseRequests', fn ($q) => $q->pending())->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request)
    {
        return view('purchase.requests.create', [
            'items' => StockItem::where('status', 'active')->buyable()->orderBy('kind')->orderBy('name')->get(),
            'selected' => $request->integer('item') ?: null,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'stock_item_id' => ['required', 'integer', Rule::exists('stock_items', 'id')->where('status', 'active')],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [], ['stock_item_id' => 'item']);
        abort_unless(StockItem::whereKey($data['stock_item_id'])->buyable()->exists(), 422, 'This item is made in the factory, not bought.');

        $pr = new PurchaseRequest($data + ['reason' => StockItem::find($data['stock_item_id'])->isLow() ? 'low_stock' : 'manual']);
        $pr->status = 'open';
        $pr->created_by = $request->user()->id;
        $pr->save();

        return redirect()->route('purchase.requests.index')->with('success', "Purchase request {$pr->code} added.");
    }

    /** Order one or many open requests from a supplier. */
    public function order(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'supplier_ledger_id' => ['required', 'integer', Rule::exists('ledgers', 'id')->where('ledger_group', 'creditors')],
            'expected_on' => ['nullable', 'date'],
            'rate' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ], ['ids.required' => 'Tick the requests to order.', 'supplier_ledger_id.required' => 'Pick the supplier.'], ['supplier_ledger_id' => 'supplier']);

        $n = PurchaseRequest::whereIn('id', $data['ids'])->where('status', 'open')->update(array_filter([
            'status' => 'ordered', 'supplier_ledger_id' => $data['supplier_ledger_id'], 'expected_on' => $data['expected_on'] ?? null,
            'rate' => $data['rate'] ?? null, 'ordered_at' => now(), 'updated_at' => now(),
        ], fn ($v) => $v !== null));

        return back()->with($n ? 'success' : 'error', $n ? "{$n} ".str('request')->plural($n).' marked ordered.' : 'Only requests still "To order" can be ordered.');
    }

    /** Goods arrived: adds them to stock. A part delivery keeps the request open for the rest. */
    public function receive(Request $request, PurchaseRequest $purchaseRequest)
    {
        abort_unless(in_array($purchaseRequest->status, ['open', 'ordered'], true), 422, 'This request is already closed.');

        $data = $request->validate([
            'received_qty' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'received_on' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:60'],
            'close' => ['nullable', 'boolean'],
        ], [], ['received_qty' => 'quantity received', 'received_on' => 'date']);

        DB::transaction(function () use ($request, $purchaseRequest, $data) {
            Stock::move($purchaseRequest->item, 'purchase_in', $data['received_qty'], $request->user(), [
                'moved_on' => $data['received_on'], 'purchase_request_id' => $purchaseRequest->id, 'reference' => $data['reference'] ?? null,
                'note' => 'Received against '.$purchaseRequest->code.($purchaseRequest->supplier ? ' from '.$purchaseRequest->supplier->name : ''),
            ]);

            $purchaseRequest->received_qty = round((float) $purchaseRequest->received_qty + (float) $data['received_qty'], 3);
            if ($purchaseRequest->outstanding() <= 0 || $request->boolean('close')) {
                $purchaseRequest->status = 'received';
            } elseif ($purchaseRequest->status === 'open') {
                $purchaseRequest->status = 'ordered';
            }
            $purchaseRequest->save();
        });

        return back()->with('success', "{$purchaseRequest->code}: ".StockItem::qty($data['received_qty']).' '.$purchaseRequest->item->unitLabel().' received into stock.');
    }

    public function cancel(Request $request, PurchaseRequest $purchaseRequest)
    {
        if (in_array($purchaseRequest->status, ['open', 'ordered'], true)) {
            $purchaseRequest->forceFill(['status' => 'cancelled'])->save();
        }

        return back()->with('success', "{$purchaseRequest->code} cancelled.");
    }

    protected function suppliers()
    {
        return Ledger::where('ledger_group', 'creditors')->where('status', 'active')->orderBy('name')->get(['id', 'name']);
    }
}
