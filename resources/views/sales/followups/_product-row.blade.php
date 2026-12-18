<div class="flex flex-wrap items-start gap-4 rounded-xl border border-slate-200 p-4" data-fu-row>
    <input type="hidden" name="products[{{ $i }}][id]" value="{{ $row['id'] ?? '' }}">
    <div class="flex h-24 w-24 shrink-0 items-center justify-center overflow-hidden rounded border border-slate-200 bg-slate-50" data-fu-preview data-photo="{{ $photo }}"></div>
    <div class="grid min-w-[240px] flex-1 gap-3 md:grid-cols-2">
        <div class="md:col-span-2">
            <select name="products[{{ $i }}][product_id]" class="form-input" aria-label="Product" data-fu-product>
                <option value="">— Not in Product Master (type the name) —</option>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}" @selected((int) ($row['product_id'] ?? 0) === $product->id)>{{ $product->code }} – {{ $product->name }}</option>
                @endforeach
            </select>
            @error("products.$i.product_id") <p class="form-error">{{ $message }}</p> @enderror
        </div>
        <div class="md:col-span-2" data-fu-name>
            <input name="products[{{ $i }}][name]" value="{{ $row['name'] ?? '' }}" maxlength="150" class="form-input" placeholder="Product name" aria-label="Product name">
            @error("products.$i.name") <p class="form-error">{{ $message }}</p> @enderror
        </div>
        <div>
            <input name="products[{{ $i }}][quantity]" type="number" min="1" step="1" value="{{ $row['quantity'] ?? '' }}" class="form-input" placeholder="Quantity (pcs)" aria-label="Quantity">
            @error("products.$i.quantity") <p class="form-error">{{ $message }}</p> @enderror
        </div>
        <div>
            <input name="products[{{ $i }}][note]" value="{{ $row['note'] ?? '' }}" maxlength="255" class="form-input" placeholder="Note" aria-label="Note">
        </div>
        <div class="md:col-span-2">
            <input type="file" name="products[{{ $i }}][image]" accept="image/png,image/jpeg,image/webp" aria-label="Product image" data-fu-file
                   class="block w-full text-sm text-slate-600 file:mr-3 file:rounded file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-brand-700 hover:file:bg-brand-100">
            @error("products.$i.image") <p class="form-error">{{ $message }}</p> @enderror
            @if ($photo)
                <label class="mt-2 flex items-center gap-2 text-sm text-slate-600">
                    <input type="checkbox" name="products[{{ $i }}][remove_image]" value="1" class="h-4 w-4 accent-red-600" data-fu-remove-image> Remove current photo
                </label>
            @endif
        </div>
    </div>
    <button type="button" class="btn btn-sm border border-red-200 bg-white text-red-600 hover:bg-red-50" data-fu-delete title="Remove product"><x-icon name="trash" class="h-4 w-4" /></button>
</div>
