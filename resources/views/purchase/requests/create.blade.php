@extends('layouts.app')

@section('title', 'New Purchase Request')
@section('breadcrumb', 'Purchase / New request')

@use('App\Models\StockItem')

@section('content')
    <form method="POST" action="{{ route('purchase.requests.store') }}" class="max-w-2xl space-y-6">
        @csrf
        <div class="card">
            <div class="card-header"><h2 class="card-title">What to buy</h2></div>
            <div class="grid gap-5 p-5">
                <x-form.select name="stock_item_id" label="Item" :options="$items->mapWithKeys(fn ($i) => [$i->id => $i->name.' ('.$i->kindLabel().' · in stock '.StockItem::qty($i->quantity).' '.$i->unitLabel().')'])->all()"
                    :value="$selected" placeholder="— Select —" required hint="Not listed? Add it in Inventory first." />
                <x-form.input name="quantity" label="Quantity" type="number" min="0.001" step="0.001" required />
                <x-form.input name="note" label="Note" maxlength="500" />
            </div>
        </div>
        <div class="flex justify-end gap-2">
            <a href="{{ route('purchase.requests.index') }}" class="btn btn-secondary">Cancel</a>
            <button class="btn btn-primary">Add request</button>
        </div>
    </form>
@endsection
