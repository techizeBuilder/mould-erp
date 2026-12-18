{{--
    One product line on the lead form, in a single row: product (search Product Master), quantity,
    what the quantity is, and cap / closure. A product that isn't in Product Master can be described
    with "Enter a custom spec", which reveals the spec fields (checked against Mould Master when saved).
    $i is the row index ("__I__" in the template), $row its values.
--}}
@use('App\Models\LeadItem')
@use('App\Models\Product')
@php
    $name = fn ($field) => "items[$i][$field]";
    $val = fn ($field, $default = null) => $row[$field] ?? $default;
    $err = fn ($field) => $errors->first("items.$i.$field");
    $productId = $val('product_id');
    $picked = $productId ? ($products->firstWhere('id', (int) $productId) ?? Product::find($productId)) : null;
    $specFields = ['product_type', 'capacity_value', 'material', 'shape', 'neck_size_mm', 'neck_type', 'weight_grams', 'colour'];
    $customOpen = ! $picked && (collect($specFields)->contains(fn ($f) => filled($val($f)) && $f !== 'capacity_unit')
        || collect($specFields)->contains(fn ($f) => $err($f)));
@endphp
<div class="rounded-xl border border-slate-200 bg-slate-50/50 p-4" data-line>
    <div class="grid items-start gap-3 md:grid-cols-12">
        <div class="md:col-span-5" data-line-product>
            <x-search-picker :name="$name('product_id')" :url="route('sales.leads.product-search')" label="Product"
                             placeholder="Search product by name or code" empty="No product matches — use “Enter a custom spec” below."
                             :value="$picked?->id" :title="$picked?->name" :meta="$picked ? collect([$picked->code, $picked->bill_name])->filter()->join(' · ') : null"
                             :image="$picked ? $picked->imageUrl() : false" />
            @if ($err('product_id'))<p class="form-error">{{ $err('product_id') }}</p>@endif
            @module('product_master', 'create')
                <a href="{{ route('masters.products.create') }}" target="_blank" class="mt-1 mr-3 inline-block text-xs font-semibold text-brand-600 hover:underline">+ Add new product to Product Master</a>
            @endmodule
        </div>
        <div class="md:col-span-2">
            <label class="form-label">Quantity <span class="text-red-600">*</span></label>
            <input name="{{ $name('quantity') }}" type="number" min="1" step="1" value="{{ $val('quantity') }}" required class="form-input" data-line-qty>
            @if ($err('quantity'))<p class="form-error">{{ $err('quantity') }}</p>@endif
        </div>
        <div class="md:col-span-2">
            <label class="form-label">Quantity is <span class="text-red-600">*</span></label>
            <select name="{{ $name('qty_basis') }}" class="form-input">
                @foreach (LeadItem::QTY_BASES as $value => $label)
                    <option value="{{ $value }}" @selected($val('qty_basis', 'per_month') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-2">
            <label class="form-label">Cap / closure</label>
            <select name="{{ $name('closure') }}" class="form-input">
                @foreach (LeadItem::CLOSURES as $value => $label)
                    <option value="{{ $value }}" @selected($val('closure', 'none') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex md:col-span-1 md:justify-end md:pt-[1.85rem]">
            <button type="button" class="btn btn-secondary btn-sm text-red-600" data-line-remove title="Remove this product" aria-label="Remove this product"><x-icon name="trash" class="h-4 w-4" /></button>
        </div>
    </div>

    <button type="button" class="mt-2 text-xs font-semibold text-brand-600 hover:underline {{ $picked ? 'hidden' : '' }}" data-line-custom-toggle>
        {{ $customOpen ? 'Hide custom spec' : 'Not in Product Master? Enter a custom spec' }}
    </button>

    <div class="mt-3 grid gap-4 rounded-lg border border-dashed border-slate-300 bg-white p-4 md:grid-cols-4 {{ $customOpen ? '' : 'hidden' }}" data-line-spec>
        <div>
            <label class="form-label">Product type <span class="text-red-600">*</span></label>
            <select name="{{ $name('product_type') }}" class="form-input" @disabled(! $customOpen)>
                <option value="">— Select —</option>
                @foreach (Product::TYPES as $value => $label)
                    <option value="{{ $value }}" @selected($val('product_type') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @if ($err('product_type'))<p class="form-error">{{ $err('product_type') }}</p>@endif
        </div>
        <div>
            <label class="form-label">Volume <span class="text-red-600">*</span></label>
            <div class="flex">
                <input name="{{ $name('capacity_value') }}" type="number" step="any" min="0" value="{{ $val('capacity_value') }}" class="form-input rounded-r-none" placeholder="e.g. 500" @disabled(! $customOpen)>
                <select name="{{ $name('capacity_unit') }}" class="form-input w-20 rounded-l-none border-l-0 bg-slate-50" aria-label="Volume unit" @disabled(! $customOpen)>
                    <option value="ml" @selected($val('capacity_unit', 'ml') === 'ml')>ml</option>
                    <option value="l" @selected($val('capacity_unit') === 'l')>L</option>
                </select>
            </div>
            @if ($err('capacity_value'))<p class="form-error">{{ $err('capacity_value') }}</p>@endif
        </div>
        <div>
            <label class="form-label">Material <span class="text-red-600">*</span></label>
            <select name="{{ $name('material') }}" class="form-input" @disabled(! $customOpen)>
                <option value="">— Select —</option>
                @foreach (Product::MATERIALS as $material)
                    <option @selected($val('material') === $material)>{{ $material }}</option>
                @endforeach
            </select>
            @if ($err('material'))<p class="form-error">{{ $err('material') }}</p>@endif
        </div>
        <div>
            <label class="form-label">Shape</label>
            <select name="{{ $name('shape') }}" class="form-input" @disabled(! $customOpen)>
                <option value="">— Any —</option>
                @foreach ($shapes as $key => $shape)
                    <option value="{{ $key }}" @selected($val('shape') === $key)>{{ $shape }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="form-label">Neck size Diameter (mm)</label>
            <input name="{{ $name('neck_size_mm') }}" type="number" step="any" min="0" value="{{ $val('neck_size_mm') }}" class="form-input" placeholder="e.g. 28" @disabled(! $customOpen)>
            @if ($err('neck_size_mm'))<p class="form-error">{{ $err('neck_size_mm') }}</p>@endif
        </div>
        <div>
            <label class="form-label">Neck type</label>
            <input name="{{ $name('neck_type') }}" list="neck-types" value="{{ $val('neck_type') }}" maxlength="50" class="form-input" placeholder="e.g. Short Neck" @disabled(! $customOpen)>
        </div>
        <div>
            <label class="form-label">Weight (g)</label>
            <input name="{{ $name('weight_grams') }}" type="number" step="any" min="0" value="{{ $val('weight_grams') }}" class="form-input" placeholder="e.g. 18" @disabled(! $customOpen)>
            @if ($err('weight_grams'))<p class="form-error">{{ $err('weight_grams') }}</p>@endif
        </div>
        <div>
            <label class="form-label">Colour</label>
            <input name="{{ $name('colour') }}" value="{{ $val('colour') }}" maxlength="50" class="form-input" placeholder="e.g. Clear, Amber" @disabled(! $customOpen)>
        </div>
    </div>
</div>
