@extends('layouts.app')

@section('title', 'Purchase')
@section('breadcrumb', 'Purchase / Requests')

@use('App\Models\PurchaseRequest')
@use('App\Models\StockItem')

@section('content')
    <div class="space-y-6">
        @if ($lowItems->isNotEmpty())
            <div class="card border-orange-200">
                <div class="card-header bg-orange-50/60">
                    <div>
                        <h2 class="card-title">Low stock, not yet requested</h2>
                        <p class="text-xs text-slate-500">These are at or below their reorder level and nothing is on order for them.</p>
                    </div>
                </div>
                <div class="divide-y divide-slate-100">
                    @foreach ($lowItems as $item)
                        <form method="POST" action="{{ route('purchase.requests.store') }}" class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                            @csrf
                            <input type="hidden" name="stock_item_id" value="{{ $item->id }}">
                            <div>
                                <div class="font-semibold text-slate-800">{{ $item->name }}</div>
                                <div class="text-xs text-red-700">In stock {{ StockItem::qty($item->quantity) }} {{ $item->unitLabel() }} · reorder level {{ StockItem::qty($item->reorder_level) }}</div>
                            </div>
                            @module('purchase', 'create')
                                <div class="flex items-center gap-2">
                                    <input name="quantity" type="number" min="0.001" step="0.001" value="{{ $item->suggestedOrderQty() ?: '' }}" required class="form-input w-32 text-right" aria-label="Quantity to buy">
                                    <span class="text-sm text-slate-500">{{ $item->unitLabel() }}</span>
                                    <button class="btn btn-primary btn-sm">Add to purchase</button>
                                </div>
                            @endmodule
                        </form>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="card">
            <div class="card-header flex-wrap">
                <div class="flex flex-wrap gap-1 text-xs">
                    @foreach (['pending' => 'To order & arriving'] + PurchaseRequest::STATUSES + ['all' => 'All'] as $key => $label)
                        @php $n = match ($key) { 'pending' => ($counts['open'] ?? 0) + ($counts['ordered'] ?? 0), 'all' => $counts->sum(), default => $counts[$key] ?? 0 }; @endphp
                        <a href="{{ route('purchase.requests.index', ['status' => $key] + request()->only(['reason', 'q'])) }}"
                           class="rounded-full px-3 py-1 font-semibold {{ $status === $key ? 'bg-navy-900 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">{{ $label }} ({{ $n }})</a>
                    @endforeach
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <form method="GET" class="flex gap-2">
                        <input type="hidden" name="status" value="{{ $status }}">
                        <select name="reason" class="form-input w-auto text-sm" aria-label="Reason" onchange="this.form.submit()">
                            <option value="">Any reason</option>
                            @foreach (PurchaseRequest::REASONS as $k => $label)<option value="{{ $k }}" @selected(request('reason') === $k)>{{ $label }}</option>@endforeach
                        </select>
                        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search…" class="form-input w-40 text-sm" aria-label="Search">
                    </form>
                    @module('purchase', 'create')
                        <a href="{{ route('purchase.requests.create') }}" class="btn btn-secondary btn-sm"><x-icon name="plus" class="h-4 w-4" /> New request</a>
                    @endmodule
                </div>
            </div>
            <x-list.tools list="purchase-requests" />
            <div class="overflow-x-auto">
                <table class="table-classic">
                    <thead>
                    <tr>
                        <th class="w-8"><input type="checkbox" data-check-all aria-label="Select all to order"></th>
                        <th>Request</th><th>Item</th><th class="text-right">Quantity</th><th>Why</th><th>Status</th><th>Supplier</th><th></th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($requests as $r)
                        <tr>
                            <td>@if ($r->status === 'open')<input type="checkbox" name="ids[]" value="{{ $r->id }}" form="bulk-order" data-list-check aria-label="Select {{ $r->code }}">@elseif ($r->status === 'ordered')<input type="checkbox" value="{{ $r->id }}" data-list-check aria-label="Select {{ $r->code }}">@endif</td>
                            <td class="whitespace-nowrap"><span class="font-mono text-xs font-semibold">{{ $r->code }}</span><div class="text-xs text-slate-500">{{ $r->created_at->format('d M Y') }}</div></td>
                            <td>
                                @module('inventory', 'view')
                                    <a href="{{ route('inventory.items.show', $r->item) }}" class="font-semibold text-slate-800 hover:text-brand-600 hover:underline">{{ $r->item->name }}</a>
                                @else
                                    <span class="font-semibold">{{ $r->item->name }}</span>
                                @endmodule
                                <div class="text-xs text-slate-500">In stock {{ StockItem::qty($r->item->quantity) }} {{ $r->item->unitLabel() }}</div>
                            </td>
                            <td class="text-right tabular-nums whitespace-nowrap">
                                {{ StockItem::qty($r->quantity) }} {{ $r->item->unitLabel() }}
                                @if ((float) $r->received_qty > 0)<div class="text-xs text-emerald-700">received {{ StockItem::qty($r->received_qty) }}</div>@endif
                            </td>
                            <td class="text-sm">
                                {{ $r->reasonLabel() }}
                                @if ($r->salesOrder)
                                    <div>
                                        @module('orders_sales', 'view')
                                            <a href="{{ route('orders.sales.show', $r->sales_order_id) }}" class="font-mono text-xs text-brand-600 hover:underline">{{ $r->salesOrder->code }}</a>
                                        @else
                                            <span class="font-mono text-xs">{{ $r->salesOrder->code }}</span>
                                        @endmodule
                                    </div>
                                @endif
                                @if ($r->note)<div class="max-w-xs text-xs text-slate-500">{{ $r->note }}</div>@endif
                            </td>
                            <td><x-list.status list="purchase-requests" :record="$r"><span class="badge {{ $r->statusTone() }}">{{ $r->statusLabel() }}</span></x-list.status></td>
                            <td class="text-sm">{{ $r->supplier?->name ?? '—' }}@if ($r->expected_on)<div class="text-xs text-slate-500">by {{ $r->expected_on->format('d M Y') }}</div>@endif @if ($r->rate)<div class="text-xs text-slate-500">@ ₹{{ (float) $r->rate }}</div>@endif</td>
                            <td class="text-right">
                                @if ($r->status === 'ordered' && $r->supplier_ledger_id)
                                    @module('purchase_orders', 'create')<a href="{{ route('documents.purchase-orders.create', ['request' => $r->id]) }}" class="btn btn-secondary btn-sm" title="Make a printed purchase order">PO</a>@endmodule
                                @endif
                                @if (in_array($r->status, ['open', 'ordered'], true))
                                    @module('purchase', 'edit')
                                        <details class="relative inline-block text-left">
                                            <summary class="btn btn-secondary btn-sm cursor-pointer list-none">Receive</summary>
                                            <form method="POST" action="{{ route('purchase.requests.receive', $r) }}" class="absolute right-0 z-20 mt-1 w-72 space-y-3 rounded-lg border border-slate-200 bg-white p-4 shadow-xl">
                                                @csrf
                                                <label class="form-label" for="rq-{{ $r->id }}">Quantity received ({{ $r->item->unitLabel() }})</label>
                                                <input id="rq-{{ $r->id }}" name="received_qty" type="number" min="0.001" step="0.001" value="{{ $r->outstanding() }}" required class="form-input text-right">
                                                <input name="received_on" type="date" value="{{ today()->format('Y-m-d') }}" required class="form-input" aria-label="Date received">
                                                <input name="reference" maxlength="60" class="form-input" placeholder="Bill / challan no." aria-label="Reference">
                                                <label class="flex items-center gap-2 text-xs"><input type="checkbox" name="close" value="1"> Close even if less than ordered</label>
                                                <button class="btn btn-primary w-full justify-center">Add to stock</button>
                                            </form>
                                        </details>
                                        <form method="POST" action="{{ route('purchase.requests.cancel', $r) }}" class="inline" data-confirm="Cancel {{ $r->code }}?">
                                            @csrf
                                            <button class="btn btn-secondary btn-sm text-red-600" title="Cancel" aria-label="Cancel {{ $r->code }}"><x-icon name="x" class="h-4 w-4" /></button>
                                        </form>
                                    @endmodule
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-8 text-center text-sm text-slate-500">Nothing here.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if ($requests->hasPages())<div class="border-t border-slate-200 px-5 py-3">{{ $requests->links() }}</div>@endif

            @module('purchase', 'edit')
                <form method="POST" action="{{ route('purchase.requests.order') }}" id="bulk-order" class="flex flex-wrap items-end gap-3 border-t border-slate-200 bg-slate-50 px-5 py-4">
                    @csrf
                    <div class="text-sm font-semibold text-slate-700">Order the ticked requests:</div>
                    <div>
                        <label class="form-label" for="supplier_ledger_id">Supplier <span class="text-red-600">*</span></label>
                        <select id="supplier_ledger_id" name="supplier_ledger_id" required class="form-input w-56">
                            <option value="">— Select —</option>
                            @foreach ($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                        </select>
                    </div>
                    <div><label class="form-label" for="expected_on">Expected by</label><input id="expected_on" name="expected_on" type="date" class="form-input"></div>
                    <div><label class="form-label" for="rate">Rate (₹, optional)</label><input id="rate" name="rate" type="number" min="0" step="0.001" class="form-input w-32"></div>
                    <button class="btn btn-primary">Mark ordered</button>
                    @error('ids') <p class="form-error w-full">{{ $message }}</p> @enderror
                    @error('supplier_ledger_id') <p class="form-error w-full">{{ $message }}</p> @enderror
                    @if ($suppliers->isEmpty())<p class="w-full text-xs text-slate-500">Add suppliers in Accounts → All Accounts (type: Suppliers) to order from them.</p>@endif
                </form>
            @endmodule
        </div>
    </div>
@endsection
