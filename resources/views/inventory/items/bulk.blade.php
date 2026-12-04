@extends('layouts.app')

@section('title', 'Bulk Stock Update')
@section('breadcrumb', 'Inventory / Bulk update')

@use('App\Models\StockItem')

{{-- One screen for a stock count and reorder settings: leave a box blank to keep it as it is. --}}
@section('content')
    <form method="POST" action="{{ route('inventory.items.bulk.update') }}" class="space-y-6">
        @csrf
        <div class="card">
            <div class="card-header flex-wrap">
                <div>
                    <h2 class="card-title">Bulk update stock</h2>
                    <p class="text-xs text-slate-500">Type the counted quantity for the items you counted; change reorder levels where needed. Blank boxes are left unchanged. Every change is recorded as a stock adjustment.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2 text-sm">
                    @foreach (['' => 'All'] + StockItem::KINDS as $k => $label)
                        <a href="{{ route('inventory.items.bulk', $k ? ['kind' => $k] : []) }}" class="rounded-full px-3 py-1 font-semibold {{ (string) request('kind') === (string) $k ? 'bg-navy-900 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">{{ $label }}</a>
                    @endforeach
                </div>
            </div>
            <div class="grid gap-4 border-b border-slate-200 p-5 sm:grid-cols-2">
                <x-form.input name="moved_on" label="Count date" type="date" :value="today()->format('Y-m-d')" required />
                <x-form.input name="note" label="Note" maxlength="255" placeholder="e.g. Month-end stock count" />
            </div>
            @error('rows') <p class="form-error px-5 pt-3">{{ $message }}</p> @enderror
            <div class="overflow-x-auto">
                <table class="table-classic">
                    <thead><tr><th>Item</th><th class="text-right">In stock now</th><th class="w-40">Counted stock</th><th class="w-36">Reorder level</th><th class="w-36">Reorder qty</th></tr></thead>
                    <tbody>
                    @forelse ($items as $item)
                        <tr class="{{ $item->isLow() ? 'bg-orange-50/60' : '' }}">
                            <td>
                                <div class="font-semibold text-slate-800">{{ $item->name }}</div>
                                <div class="text-xs text-slate-500"><span class="font-mono">{{ $item->code }}</span> · {{ $item->kindLabel() }} · {{ $item->unitLabel() }}</div>
                            </td>
                            <td class="text-right tabular-nums">{{ StockItem::qty($item->quantity) }}</td>
                            <td>
                                <input name="rows[{{ $item->id }}][counted]" type="number" min="0" step="0.001" value="{{ old("rows.{$item->id}.counted") }}" class="form-input text-right" aria-label="Counted stock of {{ $item->name }}" placeholder="—">
                                @error("rows.{$item->id}.counted") <p class="form-error">{{ $message }}</p> @enderror
                            </td>
                            <td><input name="rows[{{ $item->id }}][reorder_level]" type="number" min="0" step="0.001" value="{{ old("rows.{$item->id}.reorder_level", (float) $item->reorder_level ?: '') }}" class="form-input text-right" aria-label="Reorder level of {{ $item->name }}"></td>
                            <td><input name="rows[{{ $item->id }}][reorder_qty]" type="number" min="0" step="0.001" value="{{ old("rows.{$item->id}.reorder_qty", (float) $item->reorder_qty ?: '') }}" class="form-input text-right" aria-label="Reorder quantity of {{ $item->name }}"></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-8 text-center text-sm text-slate-500">No active stock items.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="flex justify-end gap-2">
            <a href="{{ route('inventory.items.index') }}" class="btn btn-secondary">Cancel</a>
            <button class="btn btn-primary">Save all</button>
        </div>
    </form>
@endsection
