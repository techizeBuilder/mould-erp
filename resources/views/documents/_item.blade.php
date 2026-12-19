{{-- One line of a document. Expects $i ("__I__" in the template), $row and $document. --}}
@use('App\Models\TradeDocumentItem')
@use('App\Models\Voucher')
@php
    $field = fn ($f) => "items[$i][$f]";
    $err = fn ($f) => $errors->first("items.$i.$f");
@endphp
<div class="rounded-lg border border-slate-200 p-4" data-item>
    <div class="grid items-start gap-3 md:grid-cols-[1fr_auto]">
        <x-search-picker :name="$field('product_id')" :url="route('documents.product-search')" :input-id="'doc-product-'.$i" label="Product (optional)"
            :value="$row['product_id'] ?? null" :title="$row['description'] ?? null" placeholder="Search Product Master, or just describe the item below" empty="No product found. Describe the item below instead." />
        <button type="button" class="btn btn-secondary btn-sm mt-6 text-red-600" data-item-remove title="Remove item" aria-label="Remove item"><x-icon name="trash" class="h-4 w-4" /></button>
    </div>
    <div class="mt-3 grid gap-3 sm:grid-cols-2">
        <div>
            <label class="form-label" for="doc-desc-{{ $i }}">Description <span class="text-red-600">*</span></label>
            <input id="doc-desc-{{ $i }}" name="{{ $field('description') }}" value="{{ $row['description'] ?? '' }}" maxlength="255" required class="form-input" data-item-description>
            @if ($err('description'))<p class="form-error">{{ $err('description') }}</p>@endif
        </div>
        <div>
            <label class="form-label" for="doc-detail-{{ $i }}">Line below it (italic)</label>
            <input id="doc-detail-{{ $i }}" name="{{ $field('detail') }}" value="{{ $row['detail'] ?? '' }}" maxlength="500" class="form-input" placeholder="e.g. Mold Ki Plate for Hole">
        </div>
    </div>
    <div class="mt-3 grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
        <div>
            <label class="form-label" for="doc-hsn-{{ $i }}">HSN</label>
            <input id="doc-hsn-{{ $i }}" name="{{ $field('hsn_code') }}" value="{{ $row['hsn_code'] ?? '' }}" maxlength="20" class="form-input" data-item-hsn>
        </div>
        @if ($document->type === 'purchase_order')
            <div>
                <label class="form-label" for="doc-due-{{ $i }}">Due on</label>
                <input id="doc-due-{{ $i }}" name="{{ $field('due_on') }}" type="date" value="{{ $row['due_on'] ?? '' }}" class="form-input">
            </div>
        @endif
        <div>
            <label class="form-label" for="doc-qty-{{ $i }}">Qty</label>
            <input id="doc-qty-{{ $i }}" name="{{ $field('quantity') }}" type="number" min="0.001" step="0.001" value="{{ $row['quantity'] ?? '' }}" class="form-input text-right" data-item-qty>
            @if ($err('quantity'))<p class="form-error">{{ $err('quantity') }}</p>@endif
        </div>
        <div>
            <label class="form-label" for="doc-unit-{{ $i }}">Unit</label>
            <select id="doc-unit-{{ $i }}" name="{{ $field('unit') }}" class="form-input" data-item-unit>
                @foreach (TradeDocumentItem::UNITS as $value => $text)<option value="{{ $value }}" @selected(($row['unit'] ?? 'pcs') === $value)>{{ $text }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="form-label" for="doc-rate-{{ $i }}">Rate (₹)</label>
            <input id="doc-rate-{{ $i }}" name="{{ $field('rate') }}" type="number" min="0" step="0.001" value="{{ $row['rate'] ?? '' }}" class="form-input text-right" data-item-rate>
            @if ($err('rate'))<p class="form-error">{{ $err('rate') }}</p>@endif
        </div>
        <div>
            <label class="form-label" for="doc-amount-{{ $i }}">Amount (₹)</label>
            <input id="doc-amount-{{ $i }}" name="{{ $field('amount') }}" type="number" min="0" step="0.01" value="{{ $row['amount'] ?? '' }}" class="form-input text-right" title="Filled from qty × rate; type it when there is no quantity" data-item-amount>
            @if ($err('amount'))<p class="form-error">{{ $err('amount') }}</p>@endif
        </div>
        <div>
            <label class="form-label" for="doc-gst-{{ $i }}">GST</label>
            <select id="doc-gst-{{ $i }}" name="{{ $field('gst_rate') }}" class="form-input" data-item-gst>
                @foreach (Voucher::GST_RATES as $rate)<option value="{{ $rate }}" @selected((int) ($row['gst_rate'] ?? 18) === $rate)>{{ $rate }}%</option>@endforeach
            </select>
        </div>
    </div>
</div>
