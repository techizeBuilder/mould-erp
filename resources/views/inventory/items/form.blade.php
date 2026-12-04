@extends('layouts.app')

@section('title', $item->exists ? 'Edit '.$item->name : 'New Stock Item')
@section('breadcrumb', 'Inventory / '.($item->exists ? $item->code : 'New item'))

@use('App\Models\Product')
@use('App\Models\StockItem')

@section('content')
    <form method="POST" action="{{ $item->exists ? route('inventory.items.update', $item) : route('inventory.items.store') }}" class="max-w-3xl space-y-6" data-item-form>
        @csrf
        @if ($item->exists) @method('PUT') @endif
        <div class="card">
            <div class="card-header"><h2 class="card-title">Stock item</h2>@if ($item->code)<span class="font-mono text-sm text-navy-700">{{ $item->code }}</span>@endif</div>
            <div class="grid gap-5 p-5 md:grid-cols-2">
                <x-form.input name="name" label="Name" class="md:col-span-2" :value="$item->name" required maxlength="255" placeholder="e.g. PET Resin (bottle grade)" />
                <x-form.select name="kind" label="Kind" :options="StockItem::KINDS" :value="$item->kind" required data-kind />
                <x-form.select name="unit" label="Unit" :options="StockItem::UNITS" :value="$item->unit" required />
                <div data-for-kind="raw_material">
                    <x-form.select name="material" label="Material" :options="array_combine(Product::MATERIALS, Product::MATERIALS)" :value="$item->material" placeholder="— Select —"
                        hint="Products in Product Master with this material use this raw material." />
                </div>
                <div data-for-kind="finished">
                    <x-form.select name="product_id" label="Product" :options="$products->mapWithKeys(fn ($p) => [$p->id => $p->code.' – '.$p->name])->all()" :value="$item->product_id" placeholder="— Select —" />
                </div>
                <x-form.input name="reorder_level" label="Reorder level" type="number" min="0" step="0.001" :value="(float) $item->reorder_level ?: null"
                    hint="At or below this, it shows as low stock and Purchase is asked to buy it." />
                <x-form.input name="reorder_qty" label="Reorder quantity" type="number" min="0" step="0.001" :value="(float) $item->reorder_qty ?: null" hint="How much to buy at a time." />
                @unless ($item->exists)
                    <x-form.input name="opening_stock" label="Opening stock" type="number" min="0" step="0.001" />
                @endunless
                <x-form.select name="status" label="Status" :options="StockItem::STATUSES" :value="$item->status" required />
                <x-form.input name="remarks" label="Remarks" class="md:col-span-2" :value="$item->remarks" maxlength="500" />
            </div>
        </div>
        <div class="flex justify-end gap-2">
            <a href="{{ $item->exists ? route('inventory.items.show', $item) : route('inventory.items.index') }}" class="btn btn-secondary">Cancel</a>
            <button class="btn btn-primary">Save</button>
        </div>
    </form>
@endsection

@push('scripts')
<script>
    (() => {
        const kind = document.querySelector('[data-kind]');
        const sync = () => document.querySelectorAll('[data-for-kind]').forEach((el) => el.classList.toggle('hidden', el.dataset.forKind !== kind.value));
        kind.addEventListener('change', sync);
        sync();
    })();
</script>
@endpush
