@extends('layouts.app')

@section('title', 'Stock In / Out')
@section('breadcrumb', 'Inventory / '.$item->code.' / Stock in / out')

@use('App\Models\StockItem')
@use('App\Models\StockMovement')

@section('content')
    <form method="POST" action="{{ route('inventory.items.move.store', $item) }}" class="max-w-2xl space-y-6">
        @csrf
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">{{ $item->name }}</h2>
                    <p class="text-xs text-slate-500">In stock now: <strong>{{ StockItem::qty($item->quantity) }} {{ $item->unitLabel() }}</strong></p>
                </div>
            </div>
            <div class="grid gap-5 p-5 md:grid-cols-2">
                <x-form.select name="type" label="What happened" class="md:col-span-2" :options="collect(StockMovement::TYPES)->map(fn ($t) => $t[0])->all()" :value="$type" required data-type />
                <x-form.input name="quantity" label="Quantity" type="number" min="0" step="0.001" required data-qty
                    hint="For a stock count, enter the quantity actually in stock now." />
                <x-form.input name="moved_on" label="Date" type="date" :value="today()->format('Y-m-d')" required />
                <x-form.select name="sales_order_id" label="For sales order (optional)" class="md:col-span-2" :options="$orders->mapWithKeys(fn ($o) => [$o->id => $o->code])->all()" placeholder="— None —"
                    hint="Tag raw material issued to production or goods dispatched with the order, so its stock check stays right." />
                <x-form.input name="reference" label="Reference (challan / GRN no.)" maxlength="60" />
                <x-form.input name="note" label="Note" maxlength="255" />
            </div>
        </div>
        <div class="flex justify-end gap-2">
            <a href="{{ route('inventory.items.show', $item) }}" class="btn btn-secondary">Cancel</a>
            <button class="btn btn-primary">Save</button>
        </div>
    </form>
@endsection
