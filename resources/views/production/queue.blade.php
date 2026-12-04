@extends('layouts.app')

@section('title', 'Orders to Make')
@section('breadcrumb', 'Production / Orders to make')

@use('App\Models\Product')

@section('content')
    <div class="space-y-6">
        @include('production._tabs')

        <div class="card">
            <div class="card-header flex-wrap">
                <div class="flex flex-wrap gap-1 text-xs">
                    @foreach (['open' => 'Under production & in queue', 'completed' => 'Completed', 'cancelled' => 'Cancelled', 'all' => 'All'] as $key => $label)
                        @php $n = match ($key) { 'open' => ($counts['queued'] ?? 0) + ($counts['in_production'] ?? 0), 'all' => $counts->sum(), default => $counts[$key] ?? 0 }; @endphp
                        <a href="{{ route('production.queue', ['tab' => $key] + request()->only(['type', 'q'])) }}"
                           class="rounded-full px-3 py-1 font-semibold {{ $tab === $key ? 'bg-navy-900 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">{{ $label }} ({{ $n }})</a>
                    @endforeach
                </div>
                <form method="GET" class="flex gap-2">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <select name="type" class="form-input w-auto text-sm" aria-label="Type of product" onchange="this.form.submit()">
                        <option value="">All products</option>
                        @foreach (Product::TYPES as $k => $label)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $label }}</option>@endforeach
                    </select>
                    <input type="search" name="q" value="{{ request('q') }}" placeholder="Order, product…" class="form-input w-44 text-sm" aria-label="Search">
                </form>
            </div>
            <div class="overflow-x-auto">
                <table class="table-classic">
                    <thead>
                    <tr><th>Order</th><th>Product</th><th class="text-right">To make</th><th class="text-right">Produced</th><th class="text-right">QC passed</th><th class="text-right">Rejected</th><th class="w-40">Progress</th><th>Status</th><th></th></tr>
                    </thead>
                    <tbody>
                    @forelse ($jobs as $j)
                        @php $waiting = max(0, (int) $j->produced_qty - (int) $j->approved_qty - (int) $j->rejected_qty - (int) $j->semi_qty); @endphp
                        <tr>
                            <td class="whitespace-nowrap">
                                @if ($j->salesOrder)
                                    @module('orders_sales', 'view')
                                        <a href="{{ route('orders.sales.show', $j->sales_order_id) }}" class="font-mono text-xs font-semibold text-brand-600 hover:underline">{{ $j->salesOrder->code }}</a>
                                    @else
                                        <span class="font-mono text-xs font-semibold">{{ $j->salesOrder->code }}</span>
                                    @endmodule
                                    <div class="max-w-[12rem] truncate text-xs text-slate-500">{{ $j->salesOrder->customer?->company_name }}</div>
                                    @if ($j->salesOrder->required_by)<div class="text-xs {{ $j->isOpen() && $j->salesOrder->required_by->lt(today()) ? 'font-semibold text-red-700' : 'text-slate-500' }}">by {{ $j->salesOrder->required_by->format('d M') }}</div>@endif
                                @else
                                    <span class="font-mono text-xs">{{ $j->code }}</span>
                                @endif
                            </td>
                            <td>
                                <div class="text-sm font-semibold text-slate-800">{{ $j->product->name }}</div>
                                <div class="text-xs text-slate-500">{{ $j->typeLabel() }} · {{ $j->code }}</div>
                                @if ($j->note)<div class="text-xs text-slate-500">{{ $j->note }}</div>@endif
                            </td>
                            <td class="text-right font-semibold tabular-nums">{{ number_format($j->quantity) }}</td>
                            <td class="text-right tabular-nums">{{ number_format((int) $j->produced_qty) }}@if ($waiting)<div class="text-xs text-amber-700">{{ number_format($waiting) }} at QC</div>@endif</td>
                            <td class="text-right tabular-nums text-emerald-700">{{ number_format((int) $j->approved_qty) }}</td>
                            <td class="text-right tabular-nums {{ $j->rejected_qty ? 'text-red-700' : 'text-slate-400' }}">{{ number_format((int) $j->rejected_qty) }}</td>
                            <td>
                                <div class="h-2 w-full overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full {{ $j->status === 'completed' ? 'bg-emerald-500' : 'bg-brand-500' }}" style="width: {{ $j->percent() }}%"></div></div>
                                <div class="mt-0.5 text-xs text-slate-500">{{ $j->percent() }}%@if ($j->isOpen()) · {{ number_format($j->remaining()) }} left @endif</div>
                            </td>
                            <td><span class="badge {{ $j->statusTone() }}">{{ \App\Models\ProductionJob::STATUSES[$j->status] ?? $j->status }}</span>
                                @if ($j->running && $j->isOpen())<span class="badge bg-brand-100 text-brand-800">Running</span>@endif
                                @if ($j->completed_at)<div class="text-xs text-slate-500">{{ $j->completed_at->format('d M Y') }}</div>@endif
                            </td>
                            <td class="whitespace-nowrap text-right">
                                @if ($j->isOpen())
                                    @module('production', 'edit')
                                        <form method="POST" action="{{ route('production.queue.complete', $j) }}" class="inline" data-confirm="Mark {{ $j->code }} completed with {{ number_format((int) $j->approved_qty) }} of {{ number_format($j->quantity) }} pieces passed?">
                                            @csrf
                                            <button class="btn btn-secondary btn-sm" title="Mark completed"><x-icon name="check" class="h-4 w-4" /></button>
                                        </form>
                                    @endmodule
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="py-8 text-center text-sm text-slate-500">No orders here. Approved sales orders join the queue automatically.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if ($jobs->hasPages())<div class="border-t border-slate-200 px-5 py-3">{{ $jobs->links() }}</div>@endif
        </div>
    </div>
@endsection
