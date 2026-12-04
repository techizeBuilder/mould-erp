@extends('layouts.app')

@section('title', 'Sales Order '.$order->code)
@section('breadcrumb', 'Order Management / Sales Orders / '.$order->code)

@php $canCancel = $order->canCancel() && ($order->status !== 'approved' || auth()->user()->canModule('orders_approval', 'edit')); @endphp

@section('content')
    <div class="max-w-5xl space-y-6">
        @if ($order->status === 'rejected')
            <div class="rounded border border-red-200 border-l-4 border-l-red-600 bg-red-50 px-4 py-3 text-sm text-red-800">
                Rejected by {{ $order->decider?->name ?? 'the approver' }}: <strong>{{ $order->decision_note }}</strong>
            </div>
        @elseif ($order->status === 'approved')
            <div class="rounded border border-emerald-200 border-l-4 border-l-emerald-600 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                Approved by {{ $order->decider?->name ?? 'the approver' }} on {{ $order->decided_at?->format('d M Y, h:i A') }}@if ($order->decision_note): {{ $order->decision_note }}@endif
            </div>
        @endif

        <div class="card">
            <div class="card-header flex-wrap">
                <div>
                    <div class="font-mono text-xs font-semibold text-navy-700">{{ $order->code }}</div>
                    <h2 class="card-title">Sales order <span class="badge ml-1 {{ $order->statusTone() }}">{{ $order->statusLabel() }}</span></h2>
                </div>
                <div class="flex flex-wrap gap-2 print:hidden">
                    <button type="button" onclick="window.print()" class="btn btn-secondary"><x-icon name="printer" class="h-4 w-4" /> Print</button>
                    @if ($order->isPending())
                        @module('orders_approval', 'view')
                            <a href="{{ route('orders.approval.show', $order) }}" class="btn btn-primary"><x-icon name="shield" class="h-4 w-4" /> Review for approval</a>
                        @endmodule
                    @endif
                    @if ($order->isEditable())
                        @module('orders_sales', 'edit')
                            <a href="{{ route('orders.sales.edit', $order) }}" class="btn btn-secondary"><x-icon name="pencil" class="h-4 w-4" /> Edit</a>
                            <form method="POST" action="{{ route('orders.sales.submit', $order) }}">
                                @csrf
                                <button class="btn btn-primary"><x-icon name="check" class="h-4 w-4" /> Submit for approval</button>
                            </form>
                        @endmodule
                    @endif
                    @if ($order->canDelete())
                        @module('orders_sales', 'delete')
                            <form method="POST" action="{{ route('orders.sales.destroy', $order) }}" data-confirm="Delete draft order {{ $order->code }}?">
                                @csrf @method('DELETE')
                                <button class="btn border border-red-200 bg-white text-red-600 hover:bg-red-50"><x-icon name="trash" class="h-4 w-4" /> Delete</button>
                            </form>
                        @endmodule
                    @endif
                </div>
            </div>
            @include('orders.sales._summary')
        </div>

        @if ($stockPlan)
            @php $short = collect($stockPlan['materials'])->where('shortage', '>', 0); @endphp
            <div class="card {{ $short->isNotEmpty() ? 'border-orange-200' : '' }}">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Stock check</h2>
                        <p class="text-xs text-slate-500">Finished goods not promised to other orders are used first; the rest is made from raw material (pieces × product weight, by its material in Product Master), or bought ready-made for trading products.</p>
                    </div>
                    <div class="flex items-center gap-2">
                        @if ($short->isNotEmpty())
                            <span class="badge bg-orange-100 text-orange-800">Stock short</span>
                        @else
                            <span class="badge bg-emerald-50 text-emerald-700">Enough stock</span>
                        @endif
                        @module('orders_sales', 'edit')
                            <form method="POST" action="{{ route('orders.sales.stock-check', $order) }}" class="print:hidden">
                                @csrf
                                <button class="btn btn-secondary btn-sm" title="Check stock again and send any shortfall to Purchase"><x-icon name="refresh" class="h-4 w-4" /> Re-check stock</button>
                            </form>
                        @endmodule
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="table-classic">
                        <thead><tr><th>Product</th><th class="text-right">Ordered</th><th class="text-right">From stock</th><th class="text-right">To make / buy</th><th>Raw material</th><th class="text-right">Needed</th></tr></thead>
                        <tbody>
                        @foreach ($stockPlan['lines'] as $l)
                            <tr>
                                <td><span class="font-mono text-xs">{{ $l['product']->code }}</span> <span class="text-sm">{{ $l['product']->name }}</span></td>
                                <td class="text-right tabular-nums">{{ number_format($l['ordered']) }}@if ($l['dispatched'])<div class="text-xs text-slate-500">{{ number_format($l['dispatched']) }} sent</div>@endif</td>
                                <td class="text-right tabular-nums">{{ number_format($l['from_stock']) }}</td>
                                @if ($l['finished']->isBought())
                                    <td class="text-right tabular-nums">{{ number_format($l['to_buy']) }}@if ($l['to_buy'])<div class="text-xs text-slate-500">to buy</div>@endif</td>
                                    <td class="text-sm text-slate-500">Trading product: bought ready-made</td>
                                @else
                                    <td class="text-right tabular-nums">{{ number_format($l['to_make']) }}</td>
                                    <td class="text-sm">{{ $l['raw']?->name ?? ($l['product']->material ?: '—') }}@if ($l['product']->weight_grams)<div class="text-xs text-slate-500">{{ (float) $l['product']->weight_grams }} g / piece</div>@endif</td>
                                @endif
                                <td class="text-right tabular-nums">{{ $l['raw_kg'] ? \App\Models\StockItem::qty($l['raw_kg']).' kg' : '—' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($stockPlan['materials'])
                    <div class="overflow-x-auto border-t border-slate-200">
                        <table class="table-classic">
                            <thead><tr><th>Item</th><th class="text-right">This order needs</th><th class="text-right">In stock</th><th class="text-right">On order</th><th class="text-right">Other orders need</th><th class="text-right">Short by</th></tr></thead>
                            <tbody>
                            @foreach ($stockPlan['materials'] as $m)
                                <tr>
                                    @php $u = $m['item']->unitLabel(); @endphp
                                    <td class="font-semibold">{{ $m['item']->name }}@if (! empty($m['bought']))<div class="text-xs font-normal text-slate-500">ready-made, beyond free stock</div>@endif</td>
                                    <td class="text-right tabular-nums">{{ \App\Models\StockItem::qty($m['need']) }} {{ $u }}</td>
                                    <td class="text-right tabular-nums">{{ \App\Models\StockItem::qty($m['on_hand']) }}</td>
                                    <td class="text-right tabular-nums">{{ \App\Models\StockItem::qty($m['incoming']) }}</td>
                                    <td class="text-right tabular-nums">{{ \App\Models\StockItem::qty($m['promised']) }}</td>
                                    <td class="text-right font-semibold tabular-nums {{ $m['shortage'] > 0 ? 'text-red-700' : 'text-emerald-700' }}">{{ $m['shortage'] > 0 ? \App\Models\StockItem::qty($m['shortage']).' '.$u : 'None' }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                @foreach ($stockPlan['warnings'] as $w)
                    <p class="border-t border-slate-200 px-5 py-2 text-sm text-amber-800">{{ $w }}</p>
                @endforeach
                @if ($stockRequests->isNotEmpty())
                    <div class="border-t border-slate-200 bg-sky-50/50 px-5 py-3 text-sm">
                        <span class="font-semibold">Sent to Purchase for this order:</span>
                        @foreach ($stockRequests as $r)
                            <span class="ml-2">
                                @module('purchase', 'show')
                                    <a href="{{ route('purchase.requests.index', ['status' => 'all', 'q' => $r->code]) }}" class="font-mono text-brand-600 hover:underline">{{ $r->code }}</a>
                                @else
                                    <span class="font-mono">{{ $r->code }}</span>
                                @endmodule
                                {{ \App\Models\StockItem::qty($r->quantity) }} {{ $r->item->unitLabel() }} {{ $r->item->name }} <span class="badge {{ $r->statusTone() }}">{{ $r->statusLabel() }}</span>
                            </span>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        @php $jobs = $order->productionJobs()->withProgress()->with('product')->get(); @endphp
        @if ($jobs->isNotEmpty())
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">Production</h2>
                    @module('production', 'show')
                        <a href="{{ route('production.queue', ['tab' => 'all', 'q' => $order->code]) }}" class="text-sm font-semibold text-brand-600 hover:underline print:hidden">Open in Production →</a>
                    @endmodule
                </div>
                <div class="divide-y divide-slate-100">
                    @foreach ($jobs as $j)
                        <div class="flex flex-wrap items-center gap-4 px-5 py-3 text-sm">
                            <div class="min-w-48 flex-1"><span class="font-semibold">{{ $j->product->name }}</span> <span class="text-xs text-slate-500">{{ $j->code }}</span></div>
                            <div class="tabular-nums">{{ number_format((int) $j->approved_qty) }} / {{ number_format($j->quantity) }} passed QC</div>
                            <div class="h-2 w-32 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full {{ $j->status === 'completed' ? 'bg-emerald-500' : 'bg-brand-500' }}" style="width: {{ $j->percent() }}%"></div></div>
                            <span class="badge {{ $j->statusTone() }}">{{ \App\Models\ProductionJob::STATUSES[$j->status] ?? $j->status }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if ($canCancel)
            @module('orders_sales', 'edit')
                <details class="rounded border border-red-200 bg-red-50/40 print:hidden" @if ($errors->has('reason')) open @endif>
                    <summary class="cursor-pointer px-4 py-2 text-sm font-semibold text-red-800">Cancel this order</summary>
                    <form method="POST" action="{{ route('orders.sales.cancel', $order) }}" class="flex flex-wrap items-end gap-3 border-t border-red-200 p-4" data-confirm="Cancel order {{ $order->code }}?">
                        @csrf
                        <x-form.input class="min-w-64 flex-1" name="reason" label="Reason" required maxlength="500" />
                        <button class="btn btn-danger">Cancel order</button>
                    </form>
                </details>
            @endmodule
        @endif

        @include('orders.sales._trail')

        <a href="{{ route('orders.sales.index') }}" class="inline-block text-sm font-semibold text-brand-600 hover:underline print:hidden">← Back to sales orders</a>
    </div>
@endsection
