@extends('layouts.app')

@section('title', 'POS Billing')
@section('breadcrumb', 'POS / New bill')

@use('App\Models\Product')
@use('App\Models\Voucher')

@php
    $old = [
        'items' => array_values((array) old('items', [])),
        'customer_id' => old('customer_id'),
        'customer' => old('customer'),
        'sales_order_id' => old('sales_order_id'),
        'customerLabel' => old('customer_label'),
    ];
@endphp

@section('content')
    <form method="POST" action="{{ route('pos.store') }}" id="pos" autocomplete="off" class="space-y-4">
        @csrf
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="font-display text-xl font-extrabold text-navy-900">POS — new bill</h1>
                <p class="text-sm text-slate-500">Pick the customer and products. The bill goes into Accounts as a Sale Bill and the products leave finished stock.</p>
            </div>
            @module('pos', 'show')<a href="{{ route('pos.bills') }}" class="btn btn-secondary"><x-icon name="document" class="h-4 w-4" /> POS bills</a>@endmodule
        </div>

        @if ($errors->any())
            <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                The bill was not saved:
                <ul class="mt-1 list-disc pl-5">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
            </div>
        @endif

        <div class="grid items-start gap-4 xl:grid-cols-[1fr_34rem]">
            {{-- Left: orders ready to bill, and products --}}
            <div class="space-y-4">
                <div class="card overflow-hidden">
                    <div class="flex items-center justify-between gap-3 border-b border-emerald-100 bg-gradient-to-r from-emerald-50 to-white px-4 py-2.5">
                        <h2 class="card-title flex items-center gap-2"><x-icon name="check" class="h-5 w-5 text-emerald-600" /> Orders ready to bill <span class="text-xs font-normal text-slate-500">(production complete)</span></h2>
                        <span class="badge bg-emerald-100 text-emerald-800" data-ready-count>{{ $ready->count() }}</span>
                    </div>
                    <div class="grid max-h-56 gap-2 overflow-y-auto p-3 sm:grid-cols-2 2xl:grid-cols-3" data-ready-list></div>
                </div>

                <div class="card overflow-hidden">
                    <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 px-4 py-2.5">
                        <div class="relative min-w-[14rem] flex-1">
                            <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                            <input type="search" class="form-input pl-9" placeholder="Search products…" data-product-search aria-label="Search products">
                        </div>
                        <div class="flex flex-wrap gap-1 text-xs" data-type-filter>
                            <button type="button" data-type="" class="rounded-full bg-navy-800 px-3 py-1 font-semibold text-white">All</button>
                            @foreach (Product::TYPES as $k => $label)<button type="button" data-type="{{ $k }}" class="rounded-full bg-slate-100 px-3 py-1 font-semibold text-slate-600 hover:bg-slate-200">{{ $label }}</button>@endforeach
                        </div>
                        <label class="flex items-center gap-1.5 text-xs text-slate-600"><input type="checkbox" data-in-stock checked> In stock only</label>
                    </div>
                    <div class="grid max-h-[38rem] gap-3 overflow-y-auto p-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4" data-product-grid></div>
                </div>
            </div>

            {{-- Right: the bill --}}
            <div class="card sticky top-4 overflow-hidden">
                <div class="bg-gradient-to-r from-indigo-600 to-blue-600 px-4 py-3 text-white">
                    <h2 class="font-display text-lg font-extrabold">Bill</h2>
                    <p class="text-xs text-white/80">Next number is given when you save (SAL-…).</p>
                </div>

                <div class="space-y-4 p-4">
                    {{-- Customer --}}
                    <div>
                        <div class="mb-1.5 flex items-center justify-between">
                            <span class="form-label mb-0">Customer</span>
                            <div class="flex rounded-lg bg-slate-100 p-0.5 text-xs font-semibold" data-cust-mode>
                                <button type="button" data-mode="existing" class="rounded-md px-3 py-1">Existing</button>
                                <button type="button" data-mode="new" class="rounded-md px-3 py-1">+ New customer</button>
                            </div>
                        </div>
                        <input type="hidden" name="customer_id" value="{{ $old['customer_id'] }}" data-customer-id>
                        <input type="hidden" name="customer_label" value="{{ $old['customerLabel'] }}" data-customer-label>
                        <div data-existing>
                            <div class="relative" data-cust-search-box>
                                <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input type="search" class="form-input pl-9" placeholder="Name, phone, code or GSTIN…" data-cust-search aria-label="Search customer">
                                <ul class="absolute inset-x-0 z-30 mt-1 hidden max-h-64 overflow-y-auto rounded-lg border border-slate-200 bg-white py-1 shadow-xl" data-cust-results></ul>
                            </div>
                            <div class="hidden items-start justify-between gap-3 rounded-lg border border-brand-200 bg-brand-50 px-3 py-2" data-cust-chip>
                                <div class="min-w-0">
                                    <div class="truncate text-sm font-bold text-slate-800" data-cust-name></div>
                                    <div class="truncate text-xs text-slate-500" data-cust-meta></div>
                                    <div class="text-xs" data-cust-balance></div>
                                </div>
                                <button type="button" class="shrink-0 text-xs font-semibold text-brand-600 hover:underline" data-cust-clear>Change</button>
                            </div>
                        </div>
                        <div class="hidden grid-cols-2 gap-2" data-new>
                            <input name="customer[company_name]" value="{{ $old['customer']['company_name'] ?? '' }}" class="form-input col-span-2" placeholder="Customer / company name *" data-new-field>
                            <input name="customer[phone]" value="{{ $old['customer']['phone'] ?? '' }}" class="form-input" placeholder="Mobile *" data-new-field>
                            <input name="customer[contact_person]" value="{{ $old['customer']['contact_person'] ?? '' }}" class="form-input" placeholder="Contact person" data-new-field>
                            <input name="customer[gstin]" value="{{ $old['customer']['gstin'] ?? '' }}" class="form-input uppercase" placeholder="GSTIN (optional)" data-new-field data-new-gstin>
                            <input name="customer[state]" value="{{ $old['customer']['state'] ?? '' }}" class="form-input" placeholder="State" data-new-field data-new-state>
                            <input name="customer[city]" value="{{ $old['customer']['city'] ?? '' }}" class="form-input" placeholder="City" data-new-field>
                            <input name="customer[address]" value="{{ $old['customer']['address'] ?? '' }}" class="form-input" placeholder="Address" data-new-field>
                        </div>
                    </div>

                    {{-- Order being billed --}}
                    <input type="hidden" name="sales_order_id" value="{{ $old['sales_order_id'] }}" data-order-id>
                    <div class="hidden items-center justify-between gap-2 rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-900 ring-1 ring-emerald-200" data-order-banner>
                        <span>Billing order <strong data-order-code></strong></span>
                        <button type="button" class="text-xs font-semibold text-emerald-700 hover:underline" data-order-clear>Not for an order</button>
                    </div>

                    {{-- Items --}}
                    <div>
                        <div class="mb-1.5 flex items-center justify-between">
                            <span class="form-label mb-0">Items</span>
                            <button type="button" class="text-xs font-semibold text-brand-600 hover:underline" data-add-charge>+ Other charge (freight…)</button>
                        </div>
                        <div class="space-y-2" data-cart></div>
                        <p class="rounded-lg border border-dashed border-slate-300 px-3 py-6 text-center text-sm text-slate-400" data-cart-empty>Click products on the left to add them.</p>
                    </div>

                    {{-- GST and totals --}}
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="form-label" for="gst_rate">GST rate</label>
                            <select id="gst_rate" name="gst_rate" class="form-input" data-gst>
                                @foreach (Voucher::GST_RATES as $r)<option value="{{ $r }}" @selected((string) old('gst_rate', 18) === (string) $r)>{{ $r }}%</option>@endforeach
                            </select>
                        </div>
                        <div class="flex items-end">
                            <input type="hidden" name="is_interstate" value="0">
                            <label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" name="is_interstate" value="1" data-interstate @checked(old('is_interstate'))> Other state (IGST)</label>
                        </div>
                    </div>
                    <dl class="space-y-1 rounded-lg bg-slate-50 px-3 py-2 text-sm">
                        <div class="flex justify-between"><dt class="text-slate-500">Amount before GST</dt><dd class="tabular-nums" data-t-taxable>0.00</dd></div>
                        <div class="flex justify-between" data-row-cgst><dt class="text-slate-500">CGST</dt><dd class="tabular-nums" data-t-cgst>0.00</dd></div>
                        <div class="flex justify-between" data-row-sgst><dt class="text-slate-500">SGST</dt><dd class="tabular-nums" data-t-sgst>0.00</dd></div>
                        <div class="hidden justify-between" data-row-igst><dt class="text-slate-500">IGST</dt><dd class="tabular-nums" data-t-igst>0.00</dd></div>
                        <div class="flex justify-between border-t border-slate-200 pt-1 text-lg font-extrabold text-navy-900"><dt>Total</dt><dd class="tabular-nums">₹<span data-t-total>0.00</span></dd></div>
                    </dl>

                    {{-- Payment --}}
                    <div>
                        <span class="form-label">Payment</span>
                        <div class="grid grid-cols-2 gap-2" data-pay>
                            <label class="cursor-pointer rounded-lg border-2 px-3 py-2 text-center text-sm font-bold transition" data-pay-opt="paid">
                                <input type="radio" name="payment" value="paid" class="sr-only" @checked(old('payment', 'paid') === 'paid')> ✔ Paid
                            </label>
                            <label class="cursor-pointer rounded-lg border-2 px-3 py-2 text-center text-sm font-bold transition" data-pay-opt="pending">
                                <input type="radio" name="payment" value="pending" class="sr-only" @checked(old('payment') === 'pending')> ⏳ Payment pending
                            </label>
                        </div>
                        <div class="mt-2 grid grid-cols-2 gap-2" data-paid-fields>
                            <select name="payment_mode" class="form-input" aria-label="Paid by" data-mode>
                                @foreach (Voucher::PAYMENT_MODES as $k => $label)<option value="{{ $k }}" @selected(old('payment_mode', 'cash') === $k)>{{ $label }}</option>@endforeach
                            </select>
                            <select name="money_ledger_id" class="form-input" aria-label="Received into" data-money>
                                @foreach ($moneyLedgers as $l)<option value="{{ $l->id }}" data-group="{{ $l->ledger_group }}" @selected((int) old('money_ledger_id') === $l->id)>{{ $l->name }}</option>@endforeach
                            </select>
                        </div>
                        <p class="mt-1 text-xs text-slate-500" data-pay-hint></p>
                    </div>

                    {{-- Dispatch: how the goods leave, for the gate pass --}}
                    <div class="rounded-lg border border-slate-200">
                        <label class="flex cursor-pointer items-center gap-2 px-3 py-2.5 text-sm font-semibold text-slate-800">
                            <input type="hidden" name="dispatch[enabled]" value="0">
                            <input type="checkbox" name="dispatch[enabled]" value="1" data-dispatch-on @checked(old('dispatch.enabled', '1') === '1')>
                            <x-icon name="truck" class="h-4 w-4 text-brand-600" /> Goods leave now — make a gate pass
                        </label>
                        <div class="border-t border-slate-100 p-3" data-dispatch-box>
                            @include('pos._dispatch-fields', ['values' => [], 'idPrefix' => 'pos-d'])
                            <p class="mt-2 text-xs text-slate-500">Packages are counted from each product's pieces per pack; change them if needed. Untick if the goods are not leaving yet: you can add the gate pass on the bill later.</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <div><label class="form-label" for="voucher_date">Bill date</label><input id="voucher_date" type="date" name="voucher_date" value="{{ old('voucher_date', today()->toDateString()) }}" max="{{ today()->toDateString() }}" class="form-input" required></div>
                        <div><label class="form-label" for="reference">Customer PO / ref.</label><input id="reference" name="reference" value="{{ old('reference') }}" maxlength="60" class="form-input" placeholder="Optional"></div>
                        <div class="col-span-2"><input name="narration" value="{{ old('narration') }}" maxlength="300" class="form-input" placeholder="Note on the bill (optional)" aria-label="Note"></div>
                    </div>

                    <button class="btn btn-primary w-full justify-center py-3 text-base" data-submit><x-icon name="check" class="h-5 w-5" /> Save bill · ₹<span data-t-total2>0.00</span></button>
                </div>
            </div>
        </div>
    </form>

    {{-- Picture viewer --}}
    <div class="fixed inset-0 z-[60] hidden items-center justify-center bg-slate-900/80 p-6 backdrop-blur-sm" id="zoom-box" role="dialog" aria-modal="true" aria-label="Product picture">
        <figure class="relative max-h-full max-w-4xl">
            <button type="button" class="absolute -top-3 -right-3 rounded-full bg-white p-1.5 text-slate-700 shadow-lg hover:bg-slate-100" data-zoom-close aria-label="Close"><x-icon name="x" class="h-5 w-5" /></button>
            <img src="" alt="" class="max-h-[80vh] max-w-full rounded-xl bg-white object-contain p-2 shadow-2xl" data-zoom-img>
            <figcaption class="mt-2 text-center text-sm font-semibold text-white" data-zoom-caption></figcaption>
        </figure>
    </div>
    <template id="tpl-noimg"><x-icon name="cube" class="h-8 w-8 text-slate-300" /></template>
@endsection

@push('scripts')
<script>
    (() => {
        const form = document.getElementById('pos');
        const products = @json($products), ready = @json($ready), units = @json($units), old = @json($old);
        const company = { state: @json($companyState), gstin: @json($companyGstin) };
        const urls = { customers: @json(route('pos.customers')), rates: @json(route('pos.rates', ['customer' => '__ID__'])) };
        const productBy = Object.fromEntries(products.map((p) => [String(p.id), p]));
        const q = (s) => form.querySelector(s);
        const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const money = (n) => (Math.round(n * 100) / 100).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const num = (v) => parseFloat(v || '0') || 0;
        const noImg = document.getElementById('tpl-noimg').innerHTML;
        let rates = {}, customer = null, lineNo = 0, interstateTouched = false, typeFilter = '';

        // ---- Picture viewer
        const zoomBox = document.getElementById('zoom-box');
        document.addEventListener('click', (e) => {
            const z = e.target.closest('[data-zoom]');
            if (!z) return;
            e.preventDefault(); e.stopPropagation();
            zoomBox.querySelector('[data-zoom-img]').src = z.dataset.zoom;
            zoomBox.querySelector('[data-zoom-caption]').textContent = z.dataset.zoomCaption || '';
            zoomBox.classList.replace('hidden', 'flex');
        }, true);
        zoomBox.addEventListener('click', (e) => { if (e.target === zoomBox || e.target.closest('[data-zoom-close]')) zoomBox.classList.replace('flex', 'hidden'); });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') zoomBox.classList.replace('flex', 'hidden'); });

        // ---- Products grid
        const grid = q('[data-product-grid]'), search = q('[data-product-search]'), inStock = q('[data-in-stock]');
        const renderGrid = () => {
            const t = search.value.trim().toLowerCase();
            const list = products.filter((p) => (!typeFilter || p.type === typeFilter) && (!inStock.checked || p.stock > 0)
                && (!t || `${p.name} ${p.code}`.toLowerCase().includes(t)));
            grid.innerHTML = list.length ? list.map((p) => `
                <button type="button" data-add="${p.id}" class="group flex flex-col overflow-hidden rounded-xl border border-slate-200 bg-white text-left shadow-sm transition hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-md">
                    <span class="flex h-28 items-center justify-center bg-slate-50">${p.img ? `<img src="${esc(p.img)}" alt="" loading="lazy" class="h-full w-full cursor-zoom-in object-contain p-1" data-zoom="${esc(p.img)}" data-zoom-caption="${esc(p.name)}">` : noImg}</span>
                    <span class="flex flex-1 flex-col gap-1 p-2.5">
                        <span class="line-clamp-2 text-sm font-semibold text-slate-800">${esc(p.name)}</span>
                        <span class="font-mono text-[11px] text-slate-400">${esc(p.code)}</span>
                        <span class="mt-auto flex items-center justify-between text-xs">
                            <span class="${p.stock > 0 ? 'text-emerald-700' : 'text-red-600'} font-semibold">${p.stock > 0 ? Number(p.stock).toLocaleString('en-IN') + ' pcs' : 'Out of stock'}</span>
                            <span class="rounded-full bg-brand-600 px-2 py-0.5 font-bold text-white opacity-80 group-hover:opacity-100">+ Add</span>
                        </span>
                    </span>
                </button>`).join('') : '<p class="col-span-full py-10 text-center text-sm text-slate-500">No products match.</p>';
        };
        grid.addEventListener('click', (e) => { const b = e.target.closest('[data-add]'); if (b) addProduct(productBy[b.dataset.add]); });
        search.addEventListener('input', renderGrid);
        inStock.addEventListener('change', renderGrid);
        q('[data-type-filter]').addEventListener('click', (e) => {
            const b = e.target.closest('[data-type]');
            if (!b) return;
            typeFilter = b.dataset.type;
            q('[data-type-filter]').querySelectorAll('[data-type]').forEach((x) => x.className = 'rounded-full px-3 py-1 font-semibold ' + (x === b ? 'bg-navy-800 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'));
            renderGrid();
        });

        // ---- Cart
        const cart = q('[data-cart]'), empty = q('[data-cart-empty]');
        const unitOptions = (sel) => Object.entries(units).map(([k, v]) => `<option value="${k}" ${k === sel ? 'selected' : ''}>${esc(v)}</option>`).join('');
        const addLine = (l) => {
            const i = lineNo++, p = l.product_id ? productBy[String(l.product_id)] : null;
            const row = document.createElement('div');
            row.className = 'rounded-lg border border-slate-200 p-2';
            row.dataset.line = '';
            if (p) row.dataset.product = p.id;
            row.innerHTML = `
                <input type="hidden" name="items[${i}][product_id]" value="${esc(l.product_id || '')}">
                <input type="hidden" name="items[${i}][hsn_code]" value="${esc(l.hsn_code || p?.hsn || '')}">
                <div class="flex items-start gap-2">
                    ${p ? `<span class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded bg-slate-50 ring-1 ring-slate-200">${p.img ? `<img src="${esc(p.img)}" alt="" class="h-full w-full cursor-zoom-in object-contain" data-zoom="${esc(p.img)}" data-zoom-caption="${esc(p.name)}">` : ''}</span>` : ''}
                    <input name="items[${i}][description]" value="${esc(l.description || p?.name || '')}" class="form-input min-w-0 flex-1 py-1 text-sm font-semibold" ${p ? 'readonly' : 'placeholder="e.g. Freight"'} required aria-label="Item">
                    <button type="button" class="pt-1 text-slate-300 hover:text-red-600" data-del title="Remove">✕</button>
                </div>
                <div class="mt-1.5 grid grid-cols-[1fr_6rem_1fr_auto] items-center gap-1.5">
                    <input name="items[${i}][quantity]" type="number" min="0.001" step="any" value="${esc(l.quantity ?? 1)}" class="form-input py-1 text-right text-sm" data-qty required aria-label="Quantity">
                    <select name="items[${i}][unit]" class="form-input py-1 text-sm" data-unit aria-label="Unit">${unitOptions(l.unit || (p ? 'pcs' : 'nos'))}</select>
                    <input name="items[${i}][rate]" type="number" min="0" step="any" value="${esc(l.rate ?? '')}" placeholder="Rate" class="form-input py-1 text-right text-sm" data-rate required aria-label="Rate">
                    <span class="w-24 text-right text-sm font-bold tabular-nums" data-amount>0.00</span>
                </div>
                <div class="mt-1 text-[11px]" data-stock-note></div>`;
            cart.appendChild(row);
            recalc();
            return row;
        };
        const addProduct = (p) => {
            const existing = cart.querySelector(`[data-line][data-product="${p.id}"]`);
            if (existing) {
                const qty = existing.querySelector('[data-qty]');
                qty.value = num(qty.value) + 1;
                recalc();
                qty.focus();
                return;
            }
            const row = addLine({ product_id: p.id, quantity: 1, unit: 'pcs', rate: rates[p.id] ?? '' });
            row.querySelector(rates[p.id] ? '[data-qty]' : '[data-rate]').focus();
        };
        cart.addEventListener('click', (e) => { if (e.target.closest('[data-del]')) { e.target.closest('[data-line]').remove(); recalc(); } });
        cart.addEventListener('input', recalc);
        cart.addEventListener('change', recalc);
        q('[data-add-charge]').addEventListener('click', () => addLine({ quantity: 1, unit: 'nos' }).querySelector('input[name$="[description]"]').focus());

        // What a line takes from stock: its quantity (stock is counted in the same units as orders and production).
        const piecesOf = (p, qty) => qty;

        function recalc() {
            let taxable = 0;
            const need = {};
            cart.querySelectorAll('[data-line]').forEach((row) => {
                const amt = Math.round(num(row.querySelector('[data-qty]').value) * num(row.querySelector('[data-rate]').value) * 100) / 100;
                row.querySelector('[data-amount]').textContent = money(amt);
                taxable += amt;
                const p = row.dataset.product && productBy[row.dataset.product];
                if (p) need[p.id] = (need[p.id] || 0) + piecesOf(p, num(row.querySelector('[data-qty]').value), row.querySelector('[data-unit]').value);
            });
            cart.querySelectorAll('[data-line][data-product]').forEach((row) => {
                const p = productBy[row.dataset.product], note = row.querySelector('[data-stock-note]');
                const short = need[p.id] > p.stock;
                note.className = 'mt-1 text-[11px] ' + (short ? 'font-semibold text-red-600' : 'text-slate-500');
                note.textContent = `${Number(need[p.id]).toLocaleString('en-IN')} pcs from stock · ${Number(p.stock).toLocaleString('en-IN')} in stock` + (short ? ' — not enough packed stock' : '');
            });
            empty.classList.toggle('hidden', !!cart.querySelector('[data-line]'));

            const rate = num(q('[data-gst]').value), inter = q('[data-interstate]').checked;
            const tax = Math.round(taxable * rate) / 100, cgst = inter ? 0 : Math.round(tax / 2 * 100) / 100;
            q('[data-t-taxable]').textContent = money(taxable);
            q('[data-t-cgst]').textContent = money(cgst);
            q('[data-t-sgst]').textContent = money(inter ? 0 : tax - cgst);
            q('[data-t-igst]').textContent = money(inter ? tax : 0);
            ['cgst', 'sgst'].forEach((k) => q(`[data-row-${k}]`).classList.toggle('hidden', inter));
            q('[data-row-igst]').classList.toggle('hidden', !inter);
            q('[data-row-igst]').classList.toggle('flex', inter);
            q('[data-t-total]').textContent = q('[data-t-total2]').textContent = money(taxable + tax);
            updateDispatch(taxable + tax);
        }
        q('[data-gst]').addEventListener('change', recalc);
        q('[data-interstate]').addEventListener('change', () => { interstateTouched = true; recalc(); });

        // Other state → IGST: from the customer's GSTIN (first two digits) or state, against ours.
        const autoInterstate = (state, gstin) => {
            if (interstateTouched) return;
            let inter = false;
            if (gstin && company.gstin) inter = gstin.slice(0, 2) !== company.gstin.slice(0, 2);
            else if (state && company.state) inter = state.trim().toLowerCase() !== company.state.trim().toLowerCase();
            q('[data-interstate]').checked = inter;
            recalc();
        };

        // ---- Customer: existing (search) or new
        const custId = q('[data-customer-id]'), custLabel = q('[data-customer-label]');
        const existingBox = q('[data-existing]'), newBox = q('[data-new]'), searchBox = q('[data-cust-search-box]'), chip = q('[data-cust-chip]');
        const custSearch = q('[data-cust-search]'), results = q('[data-cust-results]');
        const setMode = (mode) => {
            q('[data-cust-mode]').querySelectorAll('[data-mode]').forEach((b) => b.className = 'rounded-md px-3 py-1 ' + (b.dataset.mode === mode ? 'bg-white text-navy-900 shadow-sm' : 'text-slate-500'));
            existingBox.classList.toggle('hidden', mode !== 'existing');
            newBox.classList.toggle('hidden', mode !== 'new'); newBox.classList.toggle('grid', mode === 'new');
            newBox.querySelectorAll('[data-new-field]').forEach((el) => el.disabled = mode !== 'new');
            if (mode === 'new') { clearCustomer(); clearOrder(); newBox.querySelector('input').focus(); }
        };
        q('[data-cust-mode]').addEventListener('click', (e) => { const b = e.target.closest('[data-mode]'); if (b) setMode(b.dataset.mode); });

        const setCustomer = async (c) => {
            customer = c;
            custId.value = c.id;
            custLabel.value = JSON.stringify(c);
            q('[data-cust-name]').textContent = c.name;
            q('[data-cust-meta]').textContent = [c.code, c.phone, c.city, c.state, c.gstin].filter(Boolean).join(' · ');
            q('[data-cust-balance]').textContent = '';
            searchBox.classList.add('hidden'); chip.classList.replace('hidden', 'flex');
            results.classList.add('hidden');
            autoInterstate(c.state, c.gstin);
            setShipTo(c.ship_to);
            renderReady();
            try {
                const res = await fetch(urls.rates.replace('__ID__', c.id), { headers: { Accept: 'application/json' } });
                const j = await res.json();
                if (customer?.id !== c.id) return;
                rates = j.rates || {};
                const b = q('[data-cust-balance]');
                b.className = 'text-xs ' + (j.balance > 0 ? 'font-semibold text-amber-700' : 'text-slate-500');
                b.textContent = j.balance > 0 ? `Owes ₹${money(j.balance)} already` : (j.balance < 0 ? `Advance ₹${money(-j.balance)}` : 'Nothing owed');
                // Fill rates on lines that have none yet.
                cart.querySelectorAll('[data-line][data-product]').forEach((row) => {
                    const r = row.querySelector('[data-rate]');
                    if (!r.value && rates[row.dataset.product]) r.value = rates[row.dataset.product];
                });
                recalc();
            } catch (e) { /* rates are only a help */ }
        };
        function clearCustomer() {
            customer = null; rates = {}; custId.value = ''; custLabel.value = '';
            chip.classList.replace('flex', 'hidden'); searchBox.classList.remove('hidden');
            custSearch.value = '';
            renderReady();
        }
        q('[data-cust-clear]').addEventListener('click', () => { clearCustomer(); clearOrder(); custSearch.focus(); });

        let timer, seq = 0, found = [];
        const lookup = async () => {
            const mine = ++seq;
            results.innerHTML = '<li class="px-3 py-2 text-sm text-slate-500">Searching…</li>';
            results.classList.remove('hidden');
            try {
                const res = await fetch(urls.customers + '?q=' + encodeURIComponent(custSearch.value.trim()), { headers: { Accept: 'application/json' } });
                found = await res.json();
                if (mine !== seq) return;
                results.innerHTML = found.length ? found.map((c, i) => `<li><button type="button" data-i="${i}" class="block w-full px-3 py-2 text-left hover:bg-brand-50">
                    <span class="block text-sm font-semibold text-slate-800">${esc(c.name)}</span>
                    <span class="block text-xs text-slate-500">${esc([c.code, c.phone, c.city].filter(Boolean).join(' · '))}</span></button></li>`).join('')
                    : '<li class="px-3 py-2 text-sm text-slate-500">No customer found. Use "+ New customer".</li>';
            } catch (e) { results.innerHTML = '<li class="px-3 py-2 text-sm text-red-600">Search failed.</li>'; }
        };
        custSearch.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(lookup, 250); });
        custSearch.addEventListener('focus', lookup);
        custSearch.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); results.querySelector('[data-i]')?.click(); } });
        results.addEventListener('click', (e) => { const b = e.target.closest('[data-i]'); if (b) setCustomer(found[+b.dataset.i]); });
        document.addEventListener('click', (e) => { if (!searchBox.contains(e.target)) results.classList.add('hidden'); });
        q('[data-new-state]').addEventListener('input', (e) => autoInterstate(e.target.value, q('[data-new-gstin]').value));
        q('[data-new-gstin]').addEventListener('input', (e) => autoInterstate(q('[data-new-state]').value, e.target.value.toUpperCase()));

        // ---- Orders whose production is complete: pick one to bill it.
        const orderId = q('[data-order-id]'), banner = q('[data-order-banner]');
        function renderReady() {
            const list = customer ? [...ready.filter((o) => o.customer?.id === customer.id), ...ready.filter((o) => o.customer?.id !== customer.id)] : ready;
            document.querySelector('[data-ready-list]').innerHTML = list.length ? list.map((o) => {
                const mine = customer && o.customer?.id === customer.id, on = String(o.id) === orderId.value;
                return `<button type="button" data-order="${o.id}" class="rounded-lg border-2 p-2.5 text-left text-sm transition ${on ? 'border-emerald-500 bg-emerald-50' : (mine ? 'border-emerald-300 bg-emerald-50/50' : 'border-slate-200 hover:border-emerald-300')}">
                    <span class="flex items-center justify-between gap-2"><span class="font-mono text-xs font-bold text-navy-800">${esc(o.code)}</span><span class="font-bold tabular-nums">₹${money(o.remaining)}</span></span>
                    <span class="block truncate font-semibold text-slate-700">${esc(o.customer?.name)}</span>
                    <span class="block truncate text-xs text-slate-500">${o.lines.filter((l) => l.product_id).map((l) => esc(l.description)).join(', ')}</span>
                    ${o.billed > 0 ? `<span class="text-[11px] text-amber-700">₹${money(o.billed)} billed already</span>` : ''}
                </button>`;
            }).join('') : '<p class="col-span-full px-1 py-3 text-sm text-slate-500">No approved order has completed production and is waiting to be billed.</p>';
        }
        document.querySelector('[data-ready-list]').addEventListener('click', async (e) => {
            const b = e.target.closest('[data-order]');
            if (!b) return;
            const o = ready.find((x) => String(x.id) === b.dataset.order);
            if (cart.querySelector('[data-line]') && !confirm(`Replace the items on this bill with order ${o.code}?`)) return;
            setMode('existing');
            orderId.value = o.id;
            q('[data-order-code]').textContent = `${o.code} · ${o.customer?.name}`;
            banner.classList.replace('hidden', 'flex');
            cart.innerHTML = '';
            o.lines.forEach((l) => addLine(l));
            if ([0, 5, 12, 18, 28].includes(Math.round(o.gst))) q('[data-gst]').value = Math.round(o.gst);
            await setCustomer(o.customer);
            recalc();
        });
        function clearOrder() { orderId.value = ''; banner.classList.replace('flex', 'hidden'); renderReady(); }
        q('[data-order-clear]').addEventListener('click', clearOrder);

        // ---- Payment
        const payFields = q('[data-paid-fields]'), mode = q('[data-mode]'), moneySel = q('[data-money]');
        const paintPay = () => {
            const v = form.querySelector('input[name="payment"]:checked')?.value || 'paid';
            form.querySelectorAll('[data-pay-opt]').forEach((l) => l.className = 'cursor-pointer rounded-lg border-2 px-3 py-2 text-center text-sm font-bold transition '
                + (l.dataset.payOpt === v ? (v === 'paid' ? 'border-emerald-500 bg-emerald-50 text-emerald-800' : 'border-amber-500 bg-amber-50 text-amber-800') : 'border-slate-200 text-slate-500 hover:border-slate-300'));
            payFields.classList.toggle('hidden', v !== 'paid');
            payFields.querySelectorAll('select').forEach((s) => s.disabled = v !== 'paid');
            q('[data-pay-hint]').textContent = v === 'paid'
                ? 'Money received is entered in Accounts with this bill, so the customer owes nothing for it.'
                : 'The amount stays owed on the customer\'s account; record it later in Accounts → Money Received.';
        };
        form.querySelectorAll('input[name="payment"]').forEach((r) => r.addEventListener('change', paintPay));
        // Cash goes to Cash in Hand; UPI / bank / card / cheque to the first bank account.
        mode.addEventListener('change', () => {
            const want = mode.value === 'cash' ? 'cash' : 'bank';
            const opt = [...moneySel.options].find((o) => o.dataset.group === want);
            if (opt) moneySel.value = opt.value;
        });

        // ---- Dispatch & gate pass
        const dispatchOn = q('[data-dispatch-on]'), dispatchBox = q('[data-dispatch-box]');
        const packagesIn = q('[data-dispatch-packages]'), shipTo = q('[data-dispatch-shipto]');
        let packagesTouched = !!packagesIn.value, shipToTouched = !!shipTo.value.trim();
        packagesIn.addEventListener('input', () => packagesTouched = packagesIn.value !== '');
        shipTo.addEventListener('input', () => shipToTouched = shipTo.value.trim() !== '');
        const paintDispatch = () => {
            dispatchBox.classList.toggle('hidden', !dispatchOn.checked);
            dispatchBox.querySelectorAll('[data-dispatch-input]').forEach((el) => el.disabled = !dispatchOn.checked);
            dispatchBox.querySelector('[data-dispatch-fields]').dispatchEvent(new Event('dispatch:paint'));
        };
        dispatchOn.addEventListener('change', paintDispatch);
        // Cartons / bags from each product's pieces per pack, and the e-way bill reminder above the limit.
        function updateDispatch(total) {
            if (!packagesTouched) {
                let packs = 0;
                cart.querySelectorAll('[data-line][data-product]').forEach((row) => {
                    const p = productBy[row.dataset.product], qty = num(row.querySelector('[data-qty]').value);
                    if (p && p.ppp > 0 && qty > 0) packs += Math.ceil(qty / p.ppp);
                });
                packagesIn.value = packs || '';
            }
            q('[data-eway-hint]').classList.toggle('hidden', total <= @json($ewayLimit));
        }
        const setShipTo = (text) => { if (!shipToTouched) shipTo.value = text || ''; };
        newBox.querySelectorAll('[data-new-field]').forEach((el) => el.addEventListener('input', () => setShipTo(
            ['address', 'city', 'state'].map((k) => newBox.querySelector(`[name="customer[${k}]"]`).value.trim()).filter(Boolean).join(', '))));

        form.addEventListener('submit', (e) => {
            if (!cart.querySelector('[data-line]')) { e.preventDefault(); alert('Add at least one product to the bill.'); return; }
            if (!newBox.classList.contains('hidden')) return;
            if (!custId.value) { e.preventDefault(); alert('Pick a customer, or add a new one.'); custSearch.focus(); }
        });

        // ---- Start (and after a failed save, put the bill back as it was).
        renderGrid();
        old.items.forEach((l) => addLine(l));
        if (old.sales_order_id) {
            const o = ready.find((x) => String(x.id) === String(old.sales_order_id));
            if (o) { orderId.value = o.id; q('[data-order-code]').textContent = `${o.code} · ${o.customer?.name}`; banner.classList.replace('hidden', 'flex'); }
        }
        if (old.customer_id && old.customerLabel) { setMode('existing'); try { setCustomer(JSON.parse(old.customerLabel)); } catch (e) { /* ignore */ } }
        else if (old.customer && old.customer.company_name) setMode('new');
        else setMode('existing');
        renderReady();
        paintPay();
        paintDispatch();
        recalc();
    })();
</script>
@endpush
