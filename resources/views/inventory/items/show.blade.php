@extends('layouts.app')

@section('title', $item->name)
@section('breadcrumb', 'Inventory / '.$item->code)

@use('App\Models\StockItem')

@section('content')
    <div class="max-w-5xl space-y-6">
        <div class="card">
            <div class="card-header flex-wrap">
                <div>
                    <div class="font-mono text-xs font-semibold text-navy-700">{{ $item->code }}</div>
                    <h2 class="card-title">{{ $item->name }} @if ($item->isLow())<span class="badge ml-1 bg-red-100 text-red-700">Low stock</span>@endif</h2>
                </div>
                <div class="flex flex-wrap gap-2">
                    @module('inventory', 'create')
                        <a href="{{ route('inventory.items.move', [$item, 'type' => $item->kind === 'finished' ? 'production_in' : 'purchase_in']) }}" class="btn btn-primary"><x-icon name="plus" class="h-4 w-4" /> Stock in</a>
                        <a href="{{ route('inventory.items.move', [$item, 'type' => $item->kind === 'finished' ? 'dispatch' : 'issue']) }}" class="btn btn-secondary">Stock out</a>
                        <a href="{{ route('inventory.items.move', [$item, 'type' => 'adjust']) }}" class="btn btn-secondary">Count / adjust</a>
                    @endmodule
                    @module('inventory', 'edit')
                        <a href="{{ route('inventory.items.edit', $item) }}" class="btn btn-secondary"><x-icon name="pencil" class="h-4 w-4" /> Edit</a>
                    @endmodule
                    @module('inventory', 'delete')
                        <form method="POST" action="{{ route('inventory.items.destroy', $item) }}" data-confirm="Delete {{ $item->name }}?">
                            @csrf @method('DELETE')
                            <button class="btn border border-red-200 bg-white text-red-600 hover:bg-red-50"><x-icon name="trash" class="h-4 w-4" /></button>
                        </form>
                    @endmodule
                </div>
            </div>
            <dl class="grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-4">
                <x-detail label="In stock"><span class="text-lg font-bold {{ $item->isLow() ? 'text-red-700' : 'text-navy-900' }}">{{ StockItem::qty($item->quantity) }} {{ $item->unitLabel() }}</span></x-detail>
                <x-detail label="Reorder level">{{ StockItem::qty($item->reorder_level) }} {{ $item->unitLabel() }}</x-detail>
                <x-detail label="Reorder quantity">{{ StockItem::qty($item->reorder_qty) }} {{ $item->unitLabel() }}</x-detail>
                <x-detail label="Kind">{{ $item->kindLabel() }}@if ($item->material) · {{ $item->material }}@endif</x-detail>
                @if ($item->product)<x-detail label="Product">{{ $item->product->code }} – {{ $item->product->name }}</x-detail>@endif
                @if ($item->remarks)<x-detail label="Remarks" class="sm:col-span-2">{{ $item->remarks }}</x-detail>@endif
            </dl>
            @if ($requests->isNotEmpty())
                <div class="border-t border-slate-200 bg-sky-50/50 px-5 py-3 text-sm">
                    <span class="font-semibold">With Purchase:</span>
                    @foreach ($requests as $r)
                        <span class="ml-2">{{ $r->code }} – {{ StockItem::qty($r->outstanding()) }} {{ $item->unitLabel() }} <span class="badge {{ $r->statusTone() }}">{{ $r->statusLabel() }}</span>@if ($r->salesOrder) for {{ $r->salesOrder->code }}@endif</span>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="card">
            <div class="card-header"><h2 class="card-title">Stock movements</h2></div>
            <div class="overflow-x-auto">
                <table class="table-classic">
                    <thead><tr><th>Date</th><th>Type</th><th>For</th><th class="text-right">In / out</th><th class="text-right">Balance</th><th>By</th></tr></thead>
                    <tbody>
                    @forelse ($movements as $m)
                        <tr>
                            <td class="whitespace-nowrap">{{ $m->moved_on->format('d M Y') }}</td>
                            <td>{{ $m->typeLabel() }}@if ($m->note)<div class="text-xs text-slate-500">{{ $m->note }}</div>@endif</td>
                            <td class="text-xs">
                                @if ($m->salesOrder)<span class="font-mono">{{ $m->salesOrder->code }}</span>@endif
                                @if ($m->purchaseRequest)<span class="font-mono">{{ $m->purchaseRequest->code }}</span>@endif
                                @if ($m->reference)<div>{{ $m->reference }}</div>@endif
                            </td>
                            <td class="text-right font-semibold tabular-nums {{ (float) $m->quantity < 0 ? 'text-red-700' : 'text-emerald-700' }}">{{ (float) $m->quantity > 0 ? '+' : '' }}{{ StockItem::qty($m->quantity) }}</td>
                            <td class="text-right tabular-nums">{{ StockItem::qty($m->balance_after) }}</td>
                            <td class="text-xs text-slate-500">{{ $m->creator?->name }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-8 text-center text-sm text-slate-500">No stock movements yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if ($movements->hasPages())<div class="border-t border-slate-200 px-5 py-3">{{ $movements->links() }}</div>@endif
        </div>
    </div>
@endsection
