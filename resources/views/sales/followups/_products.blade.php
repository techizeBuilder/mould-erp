{{-- Products discussed: any number of rows, each with its own photo. Expects $followUp and $products. --}}
@php
    $lines = $followUp->exists ? $followUp->lines() : collect();
    $lines = $lines->isEmpty() && $followUp->product_id ? collect([new \App\Models\FollowUpItem(['product_id' => $followUp->product_id])]) : $lines;
    $photos = $lines->filter(fn ($l) => $l->id)->mapWithKeys(fn ($l) => [$l->id => $l->photoUrl()]);
    $rows = old('products_present')
        ? array_values(old('products', []))
        : $lines->map(fn ($l) => $l->only(['id', 'product_id', 'name', 'quantity', 'note']))->values()->all();
    $rows = $rows ?: [[]];
    $pictures = $products->mapWithKeys(fn ($p) => [$p->id => $p->imageUrl()])->filter();
@endphp
<div class="card" data-fu-products data-pictures="{{ $pictures->toJson() }}">
    <input type="hidden" name="products_present" value="1">
    <div class="card-header">
        <div>
            <h2 class="card-title">Products discussed</h2>
            <p class="text-xs text-slate-500">Pick from Product Master or type a name. Add a photo if you have one (JPG, PNG or WebP, up to 2 MB).</p>
        </div>
        <button type="button" class="btn btn-secondary btn-sm" data-fu-add><x-icon name="plus" class="h-4 w-4" /> Add product</button>
    </div>
    <div class="space-y-4 p-5" data-fu-rows>
        @error('products') <p class="form-error">{{ $message }}</p> @enderror
        @foreach ($rows as $i => $row)
            @include('sales.followups._product-row', ['i' => $i, 'row' => $row, 'photo' => $photos[$row['id'] ?? 0] ?? null])
        @endforeach
    </div>
    <template data-fu-template>
        @include('sales.followups._product-row', ['i' => '__I__', 'row' => [], 'photo' => null])
    </template>
</div>

@push('scripts')
<script>
    (() => {
        const card = document.querySelector('[data-fu-products]');
        const rows = card.querySelector('[data-fu-rows]');
        const template = card.querySelector('[data-fu-template]');
        const pictures = JSON.parse(card.dataset.pictures || '{}');
        let next = 1000;

        const preview = (row) => {
            const box = row.querySelector('[data-fu-preview]');
            const file = row.querySelector('[data-fu-file]').files[0];
            const removed = row.querySelector('[data-fu-remove-image]')?.checked;
            const src = file ? URL.createObjectURL(file)
                : (!removed && box.dataset.photo) || pictures[row.querySelector('[data-fu-product]').value] || '';
            const img = new Image();
            img.src = src;
            img.alt = '';
            img.className = 'h-full w-full object-contain';
            box.replaceChildren(...(src ? [img] : []));
        };
        const init = (row) => {
            row.querySelector('[data-fu-name]').classList.toggle('hidden', row.querySelector('[data-fu-product]').value !== '');
            preview(row);
        };

        rows.querySelectorAll('[data-fu-row]').forEach(init);
        card.querySelector('[data-fu-add]').addEventListener('click', () => {
            rows.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__I__', next++));
            init(rows.lastElementChild);
        });
        rows.addEventListener('click', (e) => e.target.closest('[data-fu-delete]')?.closest('[data-fu-row]').remove());
        rows.addEventListener('change', (e) => {
            const row = e.target.closest('[data-fu-row]');
            if (row) init(row);
        });
    })();
</script>
@endpush
