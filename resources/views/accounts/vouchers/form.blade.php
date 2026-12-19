@extends('layouts.app')

@php
    $definition = \App\Models\Voucher::TYPES[$voucher->type];
    // Also set on a new receipt / payment picked from a due bill.
    $simpleAmount = $voucher->amount !== null && $voucher->taxable_amount === null ? (float) $voucher->amount : null;
    $isBill = in_array($voucher->type, ['sales', 'purchase'], true);
@endphp

@section('title', ($voucher->exists ? 'Edit ' : 'New ').$definition['label'])
@section('breadcrumb', 'Accounts / Money Entries / '.($voucher->code ?? $definition['label']))

@use('App\Models\Voucher')

@section('content')
    @if (! empty($suggestions))
        <div class="mb-6">@include('accounts.vouchers._suggestions')</div>
    @endif

    <form method="POST" action="{{ $voucher->exists ? route('accounts.vouchers.update', $voucher) : route('accounts.vouchers.store') }}" class="max-w-4xl space-y-6" data-voucher-form>
        @csrf
        @if ($voucher->exists) @method('PUT') @endif
        <input type="hidden" name="type" value="{{ $voucher->type }}">
        @if (! empty($upload))
            <input type="hidden" name="bill_upload_id" value="{{ $upload->id }}">
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Bill photo #{{ $upload->id }}</h2>
                        <p class="text-xs text-slate-500">Uploaded {{ $upload->uploaded_at->format('d M Y, h:i A') }}@if ($upload->uploader) by {{ $upload->uploader->name }}@endif
                            @if ($upload->party_name) · {{ $upload->party_name }}@endif @if ($upload->amount) · ₹{{ \App\Support\Money::format($upload->amount) }}@endif</p>
                    </div>
                    <a href="{{ route('bill-upload.photo', $upload) }}" target="_blank" class="btn btn-secondary btn-sm">Open full size</a>
                </div>
                <div class="p-5">
                    @if ($upload->isImage())
                        <a href="{{ route('bill-upload.photo', $upload) }}" target="_blank"><img src="{{ route('bill-upload.photo', $upload) }}" alt="Bill photo" class="max-h-[28rem] w-full rounded border border-slate-200 object-contain"></a>
                    @else
                        <a href="{{ route('bill-upload.photo', $upload) }}" target="_blank" class="font-semibold text-brand-600 hover:underline">Open the uploaded PDF</a>
                    @endif
                </div>
            </div>
        @endif

        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">{{ $definition['label'] }}</h2>
                    <p class="text-xs text-slate-500">{{ $definition['hint'] }}</p>
                </div>
                <span class="font-mono text-sm font-semibold text-navy-700">{{ $voucher->code ?? $nextCode }}</span>
            </div>
            <div class="grid gap-5 p-5 md:grid-cols-2">
                @if ($isBill)
                    <x-form.select name="bill_for" label="This bill is for" class="md:col-span-2" :options="Voucher::BILL_FOR[$voucher->type]" :value="$voucher->bill_for"
                        placeholder="— Select what this bill is for —" required data-bill-for
                        hint="A products bill must list at least one product from Product Master (freight or mould charges can be added as text lines)." />
                    @if ($voucher->type === 'sales')
                        <input type="hidden" name="sales_order_id" value="{{ old('sales_order_id', $voucher->sales_order_id) }}" data-sales-order>
                        @if ($salesOrder)
                            <div class="flex items-center justify-between gap-3 rounded-lg border border-brand-200 bg-brand-50 px-3 py-2 text-sm md:col-span-2" data-sales-order-chip>
                                <span>Against sales order <span class="font-mono font-semibold">{{ $salesOrder->code }}</span>@if ($salesOrder->po_number) · PO {{ $salesOrder->po_number }}@endif</span>
                                <button type="button" class="text-xs font-semibold text-brand-600 hover:underline" data-sales-order-unlink>Unlink</button>
                            </div>
                        @endif
                    @endif
                @endif
                <x-form.input name="voucher_date" label="Date" type="date" :value="$voucher->voucher_date?->format('Y-m-d')" required />
                <x-form.input name="reference" :label="in_array($voucher->type, ['sales', 'purchase'], true) ? 'Bill / invoice no.' : 'Reference (cheque / UTR no.)'" :value="$voucher->reference" maxlength="60" />

                @if ($voucher->type !== 'journal')
                    @include('accounts.vouchers._ledger-select', ['name' => 'main_ledger_id', 'label' => $definition['main'], 'options' => $mainLedgers, 'value' => $voucher->main_ledger_id])
                    @include('accounts.vouchers._ledger-select', ['name' => 'counter_ledger_id', 'label' => $definition['counter'], 'options' => $counterLedgers, 'value' => $voucher->counter_ledger_id])
                @endif

                @if (in_array($voucher->type, ['receipt', 'payment', 'contra'], true))
                    <x-form.input name="amount" label="Amount (₹)" type="number" min="0.01" step="0.01" :value="$simpleAmount" required />
                    @if ($voucher->type !== 'contra')
                        <x-form.select name="payment_mode" label="Paid by" :options="Voucher::PAYMENT_MODES" :value="$voucher->payment_mode" placeholder="— Select —" />
                    @endif
                @elseif ($isBill)
                    <x-form.select name="gst_rate" label="GST rate" :options="collect(Voucher::GST_RATES)->mapWithKeys(fn ($r) => [$r => $r.'%'])->all()" :value="$voucher->gst_rate !== null ? (int) $voucher->gst_rate : 18" required />
                    <x-form.select name="is_interstate" label="Supply" :options="['0' => 'Within state (CGST + SGST)', '1' => 'Other state (IGST)']" :value="(int) $voucher->is_interstate" required />
                @endif
            </div>
        </div>

        @if ($isBill)
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Items</h2>
                        <p class="text-xs text-slate-500">Search Product Master for each item, or describe it. The bill amount is the total of these lines.</p>
                    </div>
                    <button type="button" class="btn btn-secondary btn-sm" data-item-add><x-icon name="plus" class="h-4 w-4" /> Add item</button>
                </div>
                <div class="space-y-3 p-5" data-items>
                    @error('items') <p class="form-error">{{ $message }}</p> @enderror
                    @foreach ($itemRows as $i => $row)
                        @include('accounts.vouchers._bill-item', ['i' => $i, 'row' => $row])
                    @endforeach
                </div>
                <template data-item-template>
                    @include('accounts.vouchers._bill-item', ['i' => '__I__', 'row' => []])
                </template>
                @if ($voucher->type === 'sales')
                    <label class="flex items-center justify-end gap-2 border-t border-slate-200 px-5 pt-3 text-sm text-slate-600">
                        <input type="hidden" name="round_off" value="0">
                        <input type="checkbox" name="round_off" value="1" class="h-4 w-4 accent-brand-600" data-round-off @checked(old('round_off', ! $voucher->exists || (float) $voucher->round_off != 0 || (float) $voucher->amount == round((float) $voucher->amount)))> Round off to the nearest rupee
                    </label>
                @endif
                <dl class="flex flex-wrap justify-end gap-x-8 gap-y-1 border-t border-slate-200 px-5 py-3 text-sm">
                    <div class="flex gap-2"><dt class="text-slate-500">Amount before GST</dt><dd class="tabular-nums" data-taxable>₹0</dd></div>
                    <div class="flex gap-2"><dt class="text-slate-500">GST</dt><dd class="tabular-nums" data-gst>₹0</dd></div>
                    <div class="flex gap-2 font-bold text-navy-900"><dt>Total</dt><dd class="tabular-nums" data-total>₹0</dd></div>
                </dl>
            </div>
        @endif

        @if ($voucher->type === 'journal')
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Lines</h2>
                        <p class="text-xs text-slate-500">Debit = goes to / increases what we have or spend. Credit = comes from / increases what we owe or earn. Both totals must match.</p>
                    </div>
                    <button type="button" class="btn btn-secondary btn-sm" data-line-add><x-icon name="plus" class="h-4 w-4" /> Add line</button>
                </div>
                <div class="space-y-3 p-5" data-lines>
                    @error('lines') <p class="form-error">{{ $message }}</p> @enderror
                    @foreach ($rows as $i => $row)
                        @include('accounts.vouchers._journal-line', ['i' => $i, 'row' => $row])
                    @endforeach
                </div>
                <template data-line-template>
                    @include('accounts.vouchers._journal-line', ['i' => '__I__', 'row' => []])
                </template>
                <dl class="flex flex-wrap justify-end gap-x-8 gap-y-1 border-t border-slate-200 px-5 py-3 text-sm">
                    <div class="flex gap-2"><dt class="text-slate-500">Debit</dt><dd class="font-semibold tabular-nums" data-sum-debit>₹0</dd></div>
                    <div class="flex gap-2"><dt class="text-slate-500">Credit</dt><dd class="font-semibold tabular-nums" data-sum-credit>₹0</dd></div>
                    <div class="flex gap-2"><dt class="text-slate-500">Difference</dt><dd class="font-semibold tabular-nums" data-sum-diff>₹0</dd></div>
                </dl>
            </div>
        @endif

        <div class="card">
            <div class="p-5">
                <label for="narration" class="form-label">Note</label>
                <textarea id="narration" name="narration" rows="2" maxlength="500" class="form-input" placeholder="What this entry is for">{{ old('narration', $voucher->narration) }}</textarea>
                @error('narration') <p class="form-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="flex justify-end gap-2">
            <a href="{{ $voucher->exists ? route('accounts.vouchers.show', $voucher) : route('accounts.vouchers.index') }}" class="btn btn-secondary">Cancel</a>
            <button class="btn btn-primary">{{ $voucher->exists ? 'Save changes' : 'Save entry' }}</button>
        </div>
    </form>
@endsection

@push('scripts')
<script>
    (() => {
        const form = document.querySelector('[data-voucher-form]');
        const inr = new Intl.NumberFormat('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const money = (v) => '₹' + inr.format(v);
        const round = (v) => Math.round((v + Number.EPSILON) * 100) / 100;
        const num = (el) => parseFloat(el?.value) || 0;

        // Sales / purchase: item lines; same arithmetic as QuotationTotals::lineAmount() and VoucherLines::gst().
        const items = form.querySelector('[data-items]');
        if (items) {
            const template = form.querySelector('[data-item-template]');
            let next = 1000;

            const refresh = () => {
                let taxable = 0;
                items.querySelectorAll('[data-item]').forEach((item) => {
                    const amount = round(num(item.querySelector('[data-item-qty]')) * num(item.querySelector('[data-item-rate]')));
                    item.querySelector('[data-item-amount]').textContent = money(amount);
                    taxable += amount;
                });
                taxable = round(taxable);
                const tax = round(taxable * num(document.getElementById('gst_rate')) / 100);
                form.querySelector('[data-taxable]').textContent = money(taxable);
                form.querySelector('[data-gst]').textContent = money(tax);
                form.querySelector('[data-total]').textContent = money(form.querySelector('[data-round-off]')?.checked ? Math.round(round(taxable + tax)) : taxable + tax);
            };

            form.querySelector('[data-item-add]').addEventListener('click', () => {
                const holder = document.createElement('div');
                holder.innerHTML = template.innerHTML.replaceAll('__I__', next++);
                const item = holder.firstElementChild;
                items.appendChild(item);
                item.querySelectorAll('[data-search-picker]').forEach((p) => window.initSearchPicker?.(p));
                refresh();
                item.querySelector('[data-picker-input]')?.focus();
            });

            items.addEventListener('click', (e) => {
                const remove = e.target.closest('[data-item-remove]');
                if (!remove) return;
                if (items.querySelectorAll('[data-item]').length <= 1) { alert('A bill needs at least one item.'); return; }
                remove.closest('[data-item]').remove();
                refresh();
            });

            // Picking a product fills in its bill name, HSN and unit.
            items.addEventListener('picker:select', (e) => {
                const item = e.target.closest('[data-item]');
                if (!item) return;
                const p = e.detail;
                item.querySelector('[data-item-description]').value = p.description ?? p.title ?? '';
                if (p.hsn_code) item.querySelector('[data-item-hsn]').value = p.hsn_code;
                const unit = item.querySelector('[data-item-unit]');
                if (p.unit && [...unit.options].some((o) => o.value === p.unit)) unit.value = p.unit;
                item.querySelector('[data-item-qty]').focus();
            });

            form.querySelector('[data-sales-order-unlink]')?.addEventListener('click', () => {
                form.querySelector('[data-sales-order]').value = '';
                form.querySelector('[data-sales-order-chip]').remove();
            });
            form.addEventListener('input', refresh);
            form.addEventListener('change', refresh);
            refresh();
        }

        // Journal: repeating lines with a live debit / credit check.
        const box = form.querySelector('[data-lines]');
        if (box) {
            const template = form.querySelector('[data-line-template]');
            let next = 1000;
            const refresh = () => {
                let debit = 0, credit = 0;
                box.querySelectorAll('[data-line]').forEach((line) => {
                    debit += num(line.querySelector('[data-debit]'));
                    credit += num(line.querySelector('[data-credit]'));
                });
                const diff = round(debit - credit);
                form.querySelector('[data-sum-debit]').textContent = money(debit);
                form.querySelector('[data-sum-credit]').textContent = money(credit);
                const out = form.querySelector('[data-sum-diff]');
                out.textContent = money(Math.abs(diff));
                out.classList.toggle('text-red-600', diff !== 0);
            };
            form.querySelector('[data-line-add]').addEventListener('click', () => {
                const holder = document.createElement('div');
                holder.innerHTML = template.innerHTML.replaceAll('__I__', next++);
                box.appendChild(holder.firstElementChild);
            });
            box.addEventListener('click', (e) => {
                const remove = e.target.closest('[data-line-remove]');
                if (!remove) return;
                if (box.querySelectorAll('[data-line]').length <= 2) { alert('A journal needs at least two lines.'); return; }
                remove.closest('[data-line]').remove();
                refresh();
            });
            form.addEventListener('input', refresh);
            refresh();
        }
    })();
</script>
@endpush
