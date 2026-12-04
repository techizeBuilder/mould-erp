@extends('layouts.app')

@section('title', 'Send to Purchase')
@section('breadcrumb', 'Inventory / Send to Purchase')

@use('App\Models\StockItem')

@section('content')
    <form method="POST" action="{{ route('inventory.items.send-to-purchase', $filters) }}" class="max-w-3xl space-y-6">
        @csrf
        @if ($skipped)
            <div class="rounded border border-amber-200 border-l-4 border-l-amber-500 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                Not sent: {{ implode('; ', $skipped) }}.
            </div>
        @endif

        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">How much to buy?</h2>
                    <p class="text-xs text-slate-500">Items without a reorder quantity need a quantity here. Tip: set the reorder level and quantity in Bulk update stock so this is filled in for you next time.</p>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="table-classic">
                    <thead><tr><th>Item</th><th class="text-right">In stock</th><th class="text-right">Reorder level</th><th class="w-48 text-right">Quantity to buy</th></tr></thead>
                    <tbody>
                    @foreach ($items as $item)
                        @php $suggested = $given[$item->id] ?? ($item->suggestedOrderQty() ?: null); @endphp
                        <tr>
                            <td>
                                <input type="hidden" name="ids[]" value="{{ $item->id }}">
                                <span class="font-semibold">{{ $item->name }}</span>
                                <div class="text-xs text-slate-500">{{ $item->kindLabel() }}</div>
                            </td>
                            <td class="text-right tabular-nums {{ $item->isLow() ? 'text-red-700' : '' }}">{{ StockItem::qty($item->quantity) }} {{ $item->unitLabel() }}</td>
                            <td class="text-right tabular-nums">{{ (float) $item->reorder_level ? StockItem::qty($item->reorder_level) : '—' }}</td>
                            <td>
                                <div class="flex items-center justify-end gap-2">
                                    <input name="qty[{{ $item->id }}]" type="number" min="0.001" step="0.001" value="{{ $suggested !== null ? (float) $suggested : '' }}" required
                                           class="form-input w-32 text-right" aria-label="Quantity of {{ $item->name }} to buy" @if ($loop->first && $suggested === null) autofocus @endif>
                                    <span class="text-sm text-slate-500">{{ $item->unitLabel() }}</span>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="flex justify-end gap-2">
            <a href="{{ route('inventory.items.index', $filters) }}" class="btn btn-secondary">Cancel</a>
            <button class="btn btn-primary">Send to Purchase</button>
        </div>
    </form>
@endsection
