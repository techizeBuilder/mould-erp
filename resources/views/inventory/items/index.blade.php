@extends('layouts.app')

@section('title', 'Inventory')
@section('breadcrumb', 'Inventory / Stock')

@use('App\Models\StockItem')

@section('content')
    <div class="space-y-6">
        <div class="grid gap-4 sm:grid-cols-3">
            <a href="{{ route('inventory.items.index', ['low' => 1]) }}" class="rounded-xl bg-gradient-to-br from-orange-500 to-red-600 p-5 text-white shadow-lg transition hover:-translate-y-0.5">
                <div class="text-[13px] font-semibold text-white/85">Low stock</div>
                <div class="mt-1 font-display text-2xl font-extrabold">{{ $lowCount }}</div>
                <div class="mt-1 text-xs text-white/75">At or below the reorder level · View list</div>
            </a>
            @if (auth()->user()->canModule('purchase', 'show'))
                <a href="{{ route('purchase.requests.index') }}" class="rounded-xl bg-gradient-to-br from-sky-500 to-indigo-600 p-5 text-white shadow-lg transition hover:-translate-y-0.5">
            @else
                <div class="rounded-xl bg-gradient-to-br from-sky-500 to-indigo-600 p-5 text-white shadow-lg">
            @endif
                <div class="text-[13px] font-semibold text-white/85">With Purchase</div>
                <div class="mt-1 font-display text-2xl font-extrabold">{{ $openRequests }}</div>
                <div class="mt-1 text-xs text-white/75">Requests to order or arriving</div>
            @if (auth()->user()->canModule('purchase', 'show'))</a>@else</div>@endif
            <div class="flex flex-col justify-center gap-2 rounded-xl border border-slate-200 bg-white p-5">
                @module('inventory', 'edit')
                    <a href="{{ route('inventory.items.bulk', request()->only(['kind'])) }}" class="btn btn-primary justify-center"><x-icon name="refresh" class="h-4 w-4" /> Bulk update stock</a>
                @endmodule
                @module('inventory', 'create')
                    <a href="{{ route('inventory.items.create') }}" class="btn btn-secondary justify-center"><x-icon name="plus" class="h-4 w-4" /> New stock item</a>
                @endmodule
            </div>
        </div>

        <div class="card">
            <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-slate-200 p-4">
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Search name, code, material…" class="form-input w-64" aria-label="Search">
                <select name="kind" class="form-input w-auto" aria-label="Kind">
                    <option value="">All kinds</option>
                    @foreach (StockItem::KINDS as $k => $label)<option value="{{ $k }}" @selected(request('kind') === $k)>{{ $label }}</option>@endforeach
                </select>
                <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="low" value="1" @checked(request()->boolean('low'))> Low stock only</label>
                <button class="btn btn-secondary">Filter</button>
            </form>

            <form method="POST" action="{{ route('inventory.items.send-to-purchase', request()->only(['low', 'kind', 'q'])) }}" data-bulk-form>
                @csrf
                <div class="overflow-x-auto">
                    <table class="table-classic">
                        <thead>
                        <tr>
                            <th class="w-8"><input type="checkbox" data-check-all aria-label="Select all"></th>
                            <th>Item</th><th>Kind</th><th class="text-right">In stock</th><th class="text-right">Reorder level</th><th class="text-right">On order</th><th></th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse ($items as $item)
                            @php $low = $item->isLow(); @endphp
                            <tr class="{{ $low ? 'bg-orange-50/60' : '' }}">
                                <td><input type="checkbox" name="ids[]" value="{{ $item->id }}" aria-label="Select {{ $item->name }}" @disabled(! $item->isBought())></td>
                                <td>
                                    <a href="{{ route('inventory.items.show', $item) }}" class="font-semibold text-slate-800 hover:text-brand-600 hover:underline">{{ $item->name }}</a>
                                    <div class="text-xs text-slate-500"><span class="font-mono">{{ $item->code }}</span>@if ($item->material) · {{ $item->material }}@endif @if ($item->status !== 'active') · Inactive @endif</div>
                                </td>
                                <td class="text-sm">{{ $item->kindLabel() }}</td>
                                <td class="text-right font-semibold tabular-nums {{ $low ? 'text-red-700' : '' }}">{{ StockItem::qty($item->quantity) }} <span class="text-xs font-normal text-slate-500">{{ $item->unitLabel() }}</span>
                                    @if ($low)<div><span class="badge bg-red-100 text-red-700">Low</span></div>@endif
                                </td>
                                <td class="text-right tabular-nums text-slate-600">{{ (float) $item->reorder_level ? StockItem::qty($item->reorder_level) : '—' }}</td>
                                <td class="text-right tabular-nums text-sky-700">{{ (float) $item->on_order ? StockItem::qty($item->on_order) : '—' }}</td>
                                <td class="text-right">
                                    @module('inventory', 'create')
                                        <div class="flex justify-end gap-1">
                                            <a href="{{ route('inventory.items.move', [$item, 'type' => $item->kind === 'finished' ? 'production_in' : 'purchase_in']) }}" class="btn btn-secondary btn-sm">In</a>
                                            <a href="{{ route('inventory.items.move', [$item, 'type' => $item->kind === 'finished' ? 'dispatch' : 'issue']) }}" class="btn btn-secondary btn-sm">Out</a>
                                        </div>
                                    @endmodule
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="py-8 text-center text-sm text-slate-500">No stock items match.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @module('inventory', 'create')
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-5 py-3">
                        <span class="text-xs text-slate-500">Tick raw materials, packing or consumables to ask Purchase to buy them (suggested quantity: up to the reorder level, at least the reorder quantity).</span>
                        <button class="btn btn-primary btn-sm"><x-icon name="truck" class="h-4 w-4" /> Send selected to Purchase</button>
                    </div>
                @endmodule
            </form>
            @if ($items->hasPages())<div class="border-t border-slate-200 px-5 py-3">{{ $items->links() }}</div>@endif
        </div>
    </div>
@endsection

@push('scripts')
<script>
    document.querySelector('[data-check-all]')?.addEventListener('change', (e) => {
        document.querySelectorAll('[data-bulk-form] input[name="ids[]"]:not(:disabled)').forEach((box) => { box.checked = e.target.checked; });
    });
</script>
@endpush
