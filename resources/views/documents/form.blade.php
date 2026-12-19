@extends('layouts.app')

@php
    $label = $definition['label'];
    $base = 'documents.'.$definition['uri'];
@endphp

@section('title', ($document->exists ? 'Edit ' : 'New ').$label)
@section('breadcrumb', 'Bills & Documents / '.str($label)->plural().' / '.($document->exists ? $document->number : 'New'))

@section('content')
    <form method="POST" action="{{ $document->exists ? $document->routeTo('update') : route("$base.store") }}" class="max-w-4xl space-y-6" data-document-form>
        @csrf
        @if ($document->exists) @method('PUT') @endif

        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">{{ $label }}</h2>
                    <p class="text-xs text-slate-500">{{ $definition['hint'] }}</p>
                </div>
            </div>
            <div class="grid gap-5 p-5 md:grid-cols-2">
                <x-form.input name="number" :label="$label.' no.'" :value="$document->number" maxlength="40" required hint="Change it to continue your own series; the next one counts on from it." />
                <x-form.input name="doc_date" label="Date" type="date" :value="$document->doc_date?->format('Y-m-d')" required />
                <div>
                    <label for="party_ledger_id" class="form-label">{{ $definition['party'] }} <span class="text-red-600">*</span></label>
                    <select id="party_ledger_id" name="party_ledger_id" required class="form-input" data-party>
                        <option value="">— Select —</option>
                        @foreach ($parties as $p)<option value="{{ $p['id'] }}" data-interstate="{{ (int) $p['interstate'] }}" @selected((int) old('party_ledger_id', $document->party_ledger_id) === $p['id'])>{{ $p['name'] }}</option>@endforeach
                    </select>
                    <p class="mt-1 text-xs text-slate-500">Name, address and GSTIN are printed from their account.
                        @module('accounts_ledgers', 'create')<a href="{{ route('accounts.ledgers.create') }}" target="_blank" class="font-semibold text-brand-600 hover:underline">Add a new party</a>@endmodule</p>
                    @error('party_ledger_id') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <x-form.select name="is_interstate" label="GST" :options="['0' => 'Within state (CGST + SGST)', '1' => 'Other state (IGST)']" :value="(int) $document->is_interstate" required data-interstate-select />
                <x-form.input name="title" label="Printed heading" :value="$document->title" maxlength="60" required />
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Items</h2>
                    <p class="text-xs text-slate-500">Leave quantity and rate blank to enter only an amount, e.g. for a rate difference.</p>
                </div>
                <button type="button" class="btn btn-secondary btn-sm" data-item-add><x-icon name="plus" class="h-4 w-4" /> Add item</button>
            </div>
            <div class="space-y-3 p-5" data-items>
                @error('items') <p class="form-error">{{ $message }}</p> @enderror
                @foreach ($rows as $i => $row)
                    @include('documents._item', ['i' => $i, 'row' => $row])
                @endforeach
            </div>
            <template data-item-template>@include('documents._item', ['i' => '__I__', 'row' => []])</template>
            <div class="flex flex-wrap items-center justify-end gap-x-8 gap-y-2 border-t border-slate-200 px-5 py-3 text-sm">
                <label class="flex items-center gap-2 text-slate-600">
                    <input type="hidden" name="round_off" value="0">
                    <input type="checkbox" name="round_off" value="1" class="h-4 w-4 accent-brand-600" data-round-off @checked(old('round_off', ! $document->exists || (float) $document->total == round((float) $document->total)))> Round off
                </label>
                <span>Before GST <strong class="tabular-nums" data-taxable>₹0</strong></span>
                <span>GST <strong class="tabular-nums" data-gst>₹0</strong></span>
                <span class="text-base font-bold text-navy-900">Total <span class="tabular-nums" data-total>₹0</span></span>
            </div>
        </div>

        @include('documents._details')

        <div class="flex justify-end gap-2">
            <a href="{{ route("$base.index") }}" class="btn btn-secondary">Cancel</a>
            <button class="btn btn-primary">Save and open print</button>
        </div>
    </form>
@endsection

@push('scripts')
<script>
    (() => {
        const form = document.querySelector('[data-document-form]');
        const items = form.querySelector('[data-items]');
        const template = form.querySelector('[data-item-template]');
        const inr = new Intl.NumberFormat('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const round = (v) => Math.round((v + Number.EPSILON) * 100) / 100;
        const of = (item, name) => item.querySelector(`[data-item-${name}]`);
        let next = 1000;

        // Same arithmetic as TradeDocument::store(): GST on each rate's total, then the round off.
        const refresh = () => {
            const rates = {};
            items.querySelectorAll('[data-item]').forEach((item) => {
                const qty = of(item, 'qty').value, rate = of(item, 'rate').value, amount = of(item, 'amount');
                const follows = qty !== '' && rate !== '';
                amount.readOnly = follows;
                amount.classList.toggle('bg-slate-50', follows);
                if (follows) amount.value = round(parseFloat(qty) * parseFloat(rate)).toFixed(2);
                const gst = of(item, 'gst').value;
                rates[gst] = (rates[gst] || 0) + (parseFloat(amount.value) || 0);
            });
            let taxable = 0, tax = 0;
            Object.entries(rates).forEach(([rate, sum]) => { taxable += round(sum); tax += round(round(sum) * rate / 100); });
            const exact = round(taxable + tax);
            const show = (name, v) => { form.querySelector(`[data-${name}]`).textContent = '₹' + inr.format(v); };
            show('taxable', taxable);
            show('gst', tax);
            show('total', form.querySelector('[data-round-off]').checked ? Math.round(exact) : exact);
        };

        form.querySelector('[data-item-add]').addEventListener('click', () => {
            const holder = document.createElement('div');
            holder.innerHTML = template.innerHTML.replaceAll('__I__', next++);
            const item = holder.firstElementChild;
            items.appendChild(item);
            item.querySelectorAll('[data-search-picker]').forEach((p) => window.initSearchPicker?.(p));
            refresh();
        });
        items.addEventListener('click', (e) => {
            const remove = e.target.closest('[data-item-remove]');
            if (!remove) return;
            if (items.querySelectorAll('[data-item]').length <= 1) { alert('At least one item is needed.'); return; }
            remove.closest('[data-item]').remove();
            refresh();
        });
        items.addEventListener('picker:select', (e) => {
            const item = e.target.closest('[data-item]'), p = e.detail;
            of(item, 'description').value = p.description ?? p.title ?? '';
            if (p.hsn_code) of(item, 'hsn').value = p.hsn_code;
            const unit = of(item, 'unit');
            if (p.unit && [...unit.options].some((o) => o.value === p.unit)) unit.value = p.unit;
        });
        // The party's state decides the kind of GST; it can still be changed by hand.
        form.querySelector('[data-party]').addEventListener('change', (e) => {
            const option = e.target.selectedOptions[0];
            if (option?.value) document.getElementById('is_interstate').value = option.dataset.interstate;
        });
        form.addEventListener('input', refresh);
        form.addEventListener('change', refresh);
        refresh();
    })();
</script>
@endpush
