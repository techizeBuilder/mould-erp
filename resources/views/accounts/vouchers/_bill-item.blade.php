{{-- One item line on a sale / purchase bill. Expects $i ("__I__" in the template) and $row. --}}
@use('App\Models\VoucherItem')
@php
    $field = fn ($f) => "items[$i][$f]";
    $err = fn ($f) => $errors->first("items.$i.$f");
    $productId = $row['product_id'] ?? null;
@endphp
<div class="rounded-lg border border-slate-200 p-4" data-item>
    <div class="grid items-start gap-3 md:grid-cols-[1fr_auto]">
        <div data-item-product>
            <x-search-picker :name="$field('product_id')" :url="route('accounts.vouchers.product-search')" :input-id="'item-product-'.$i"
                label="Product"
                :value="$productId" :title="$row['product_title'] ?? ($row['description'] ?? null)" :meta="$row['product_meta'] ?? null"
                placeholder="Search Product Master by code or name…" empty="No product found. Describe the item below instead." />
            @if ($err('product_id'))<p class="form-error">{{ $err('product_id') }}</p>@endif
        </div>
        <button type="button" class="btn btn-secondary btn-sm mt-6 text-red-600" data-item-remove title="Remove item" aria-label="Remove item"><x-icon name="trash" class="h-4 w-4" /></button>
    </div>

    <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_7rem_7rem_7rem_8rem_8rem]">
        <div class="sm:col-span-2 lg:col-span-1">
            <label class="form-label" for="item-desc-{{ $i }}">Description <span class="text-red-600">*</span></label>
            <input id="item-desc-{{ $i }}" name="{{ $field('description') }}" value="{{ $row['description'] ?? '' }}" maxlength="255" required class="form-input" placeholder="What is being billed" data-item-description>
            @if ($err('description'))<p class="form-error">{{ $err('description') }}</p>@endif
            <input name="{{ $field('detail') }}" value="{{ $row['detail'] ?? '' }}" maxlength="500" class="form-input mt-1 text-sm" placeholder="Printed below it, e.g. 67 PKT *45 PCS (optional)" aria-label="Line note">
        </div>
        <div>
            <label class="form-label" for="item-hsn-{{ $i }}">HSN</label>
            <input id="item-hsn-{{ $i }}" name="{{ $field('hsn_code') }}" value="{{ $row['hsn_code'] ?? '' }}" maxlength="20" class="form-input" data-item-hsn>
        </div>
        <div>
            <label class="form-label" for="item-qty-{{ $i }}">Qty <span class="text-red-600">*</span></label>
            <input id="item-qty-{{ $i }}" name="{{ $field('quantity') }}" type="number" min="0.001" step="0.001" value="{{ $row['quantity'] ?? '' }}" required class="form-input text-right" data-item-qty>
            @if ($err('quantity'))<p class="form-error">{{ $err('quantity') }}</p>@endif
        </div>
        <div>
            <label class="form-label" for="item-unit-{{ $i }}">Unit</label>
            <select id="item-unit-{{ $i }}" name="{{ $field('unit') }}" class="form-input" data-item-unit>
                @foreach (VoucherItem::UNITS as $value => $label)
                    <option value="{{ $value }}" @selected(($row['unit'] ?? 'pcs') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="form-label" for="item-rate-{{ $i }}">Rate (₹) <span class="text-red-600">*</span></label>
            <input id="item-rate-{{ $i }}" name="{{ $field('rate') }}" type="number" min="0" step="0.001" value="{{ $row['rate'] ?? '' }}" required class="form-input text-right" data-item-rate>
            @if ($err('rate'))<p class="form-error">{{ $err('rate') }}</p>@endif
        </div>
        <div>
            <span class="form-label">Amount</span>
            <div class="rounded bg-slate-50 px-3 py-2 text-right font-semibold tabular-nums text-navy-900" data-item-amount>₹0.00</div>
        </div>
    </div>
</div>
