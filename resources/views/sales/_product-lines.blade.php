{{-- The repeating product lines of a lead or quotation. Expects $rows, $mode, $products, $shapes, $neckTypes. --}}
@php $linePartial = $mode === 'lead' ? 'sales._lead-line' : 'sales._product-line'; @endphp
<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">{{ $mode === 'lead' ? 'Products required' : 'Products quoted' }}</h2>
            <p class="text-xs text-slate-500">
                {{ $mode === 'lead'
                    ? 'Search Product Master for each product. For something not in it, enter a custom spec — it is checked against Mould Master when saved.'
                    : 'Pick from Product Master, or enter a custom spec. Custom specs are checked against Mould Master when saved.' }}
            </p>
        </div>
        <button type="button" class="btn btn-secondary btn-sm" data-line-add><x-icon name="plus" class="h-4 w-4" /> Add product</button>
    </div>
    <div class="space-y-4 p-5" data-lines>
        @error('items') <p class="form-error">{{ $message }}</p> @enderror
        @foreach ($rows as $i => $row)
            @include($linePartial, ['i' => $i, 'row' => $row])
        @endforeach
    </div>
    <datalist id="neck-types">@foreach ($neckTypes as $n)<option value="{{ $n }}">@endforeach</datalist>
    <template data-line-template>
        @include($linePartial, ['i' => '__I__', 'row' => []])
    </template>
</div>

@push('scripts')
<script>
    (() => {
        const box = document.querySelector('[data-lines]');
        const template = document.querySelector('[data-line-template]');
        let next = box.querySelectorAll('[data-line]').length + 1000;

        const productId = (line) => line.querySelector('[data-line-product] [data-picker-value], select[data-line-product]')?.value || '';

        // The spec fields are for products not in Product Master: hidden (and not posted) once a product is chosen.
        const showSpec = (line, open) => {
            const spec = line.querySelector('[data-line-spec]');
            spec.classList.toggle('hidden', !open);
            spec.querySelectorAll('input, select').forEach((f) => { f.disabled = !open; });
            const toggle = line.querySelector('[data-line-custom-toggle]');
            if (toggle) {
                toggle.classList.toggle('hidden', productId(line) !== '');
                toggle.textContent = open ? 'Hide custom spec' : 'Not in Product Master? Enter a custom spec';
            }
        };

        // Quotation lines: a dropdown, and the spec shows whenever no product is picked.
        const syncQuoteLine = (line) => showSpec(line, productId(line) === '');

        const setupLine = (line) => {
            line.querySelectorAll('[data-search-picker]').forEach((p) => window.initSearchPicker?.(p));
            if (!line.querySelector('[data-line-custom-toggle]')) syncQuoteLine(line);
        };

        box.querySelectorAll('[data-line]').forEach(setupLine);

        box.addEventListener('change', (e) => {
            if (e.target.matches('select[data-line-product]')) syncQuoteLine(e.target.closest('[data-line]'));
        });
        // Lead lines: picking a product closes the custom spec; clearing it shows the link again.
        box.addEventListener('picker:select', (e) => { const line = e.target.closest('[data-line]'); if (line) showSpec(line, false); });
        box.addEventListener('picker:clear', (e) => { const line = e.target.closest('[data-line]'); if (line) showSpec(line, false); });

        box.addEventListener('click', (e) => {
            const toggle = e.target.closest('[data-line-custom-toggle]');
            if (toggle) {
                const line = toggle.closest('[data-line]');
                showSpec(line, line.querySelector('[data-line-spec]').classList.contains('hidden'));
                return;
            }
            const remove = e.target.closest('[data-line-remove]');
            if (!remove) return;
            if (box.querySelectorAll('[data-line]').length === 1) { alert('Keep at least one product.'); return; }
            remove.closest('[data-line]').remove();
            box.dispatchEvent(new Event('input', { bubbles: true }));
        });

        document.querySelector('[data-line-add]').addEventListener('click', () => {
            const holder = document.createElement('div');
            holder.innerHTML = template.innerHTML.replaceAll('__I__', next++);
            const line = holder.firstElementChild;
            box.appendChild(line);
            setupLine(line);
            line.querySelector('[data-picker-input]')?.focus();
        });
    })();
</script>
@endpush
