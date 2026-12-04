{{--
    The "payment received" fields shown in the Mark Won and Record payment popups.
    Expects $moneyAccounts (cash / bank accounts), $quotation, $suggested (amount to pre-fill, or null).
    $ask: true on Mark Won, where the buyer may not have paid anything yet.
--}}
@use('App\Models\Voucher')
@php
    $paid = old('payment_received', $errors->hasAny(['payment_amount', 'payment_mode', 'payment_ledger_id', 'payment_date']) ? '1' : '0');
    $cashId = $moneyAccounts->firstWhere('ledger_group', 'cash')?->id;
    $bankId = $moneyAccounts->firstWhere('ledger_group', 'bank')?->id;
    $mode = old('payment_mode', 'upi');
@endphp
<div class="space-y-4" data-payment-fields data-cash="{{ $cashId }}" data-bank="{{ $bankId }}">
    @if ($ask)
        <div class="grid gap-2 sm:grid-cols-2">
            @foreach (['0' => ['No, not yet', 'The order is confirmed; payment comes later.'], '1' => ['Yes, payment received', 'Record it in Accounts against this order.']] as $value => [$title, $hint])
                <label class="flex cursor-pointer gap-3 rounded-lg border border-slate-300 bg-white p-3 transition has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50 has-[:checked]:ring-2 has-[:checked]:ring-brand-100">
                    <input type="radio" name="payment_received" value="{{ $value }}" class="mt-0.5 h-4 w-4 accent-brand-600" @checked($paid === $value) data-paid-choice>
                    <span><span class="block text-sm font-semibold text-slate-800">{{ $title }}</span><span class="block text-xs text-slate-500">{{ $hint }}</span></span>
                </label>
            @endforeach
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 {{ $ask && $paid !== '1' ? 'hidden' : '' }}" data-paid-details>
        <div>
            <label for="payment_amount" class="form-label">Amount received (₹) <span class="text-red-600">*</span></label>
            <input id="payment_amount" name="payment_amount" type="number" min="0.01" step="0.01" value="{{ old('payment_amount', $suggested) }}" class="form-input" placeholder="e.g. 25000">
            <p class="mt-1 text-xs text-slate-500">Order total ₹{{ \App\Support\Money::format($quotation->total) }}@if ($quotation->status === 'won') · still due ₹{{ \App\Support\Money::format($quotation->balanceDue()) }}@endif</p>
            @error('payment_amount') <p class="form-error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="payment_mode" class="form-label">Paid by <span class="text-red-600">*</span></label>
            <select id="payment_mode" name="payment_mode" class="form-input" data-payment-mode>
                @foreach (Voucher::PAYMENT_MODES as $value => $label)
                    <option value="{{ $value }}" @selected($mode === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('payment_mode') <p class="form-error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="payment_ledger_id" class="form-label">Money went into <span class="text-red-600">*</span></label>
            <select id="payment_ledger_id" name="payment_ledger_id" class="form-input" data-payment-into>
                @foreach ($moneyAccounts as $account)
                    <option value="{{ $account->id }}" @selected((int) old('payment_ledger_id', $mode === 'cash' ? $cashId : ($bankId ?? $cashId)) === $account->id)>{{ $account->name }}</option>
                @endforeach
            </select>
            @error('payment_ledger_id') <p class="form-error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="payment_date" class="form-label">Date received <span class="text-red-600">*</span></label>
            <input id="payment_date" name="payment_date" type="date" value="{{ old('payment_date', now()->format('Y-m-d')) }}" max="{{ now()->format('Y-m-d') }}" class="form-input">
            @error('payment_date') <p class="form-error">{{ $message }}</p> @enderror
        </div>
        <div class="sm:col-span-2">
            <label for="payment_reference" class="form-label">Reference</label>
            <input id="payment_reference" name="payment_reference" value="{{ old('payment_reference') }}" maxlength="60" class="form-input" placeholder="UPI / UTR / cheque number (optional)">
            @error('payment_reference') <p class="form-error">{{ $message }}</p> @enderror
        </div>
        <p class="rounded-lg bg-emerald-50 px-3 py-2 text-xs text-emerald-800 sm:col-span-2">
            This is saved in <strong>Accounts → Money Entries</strong> as money received from {{ $quotation->customer?->company_name ?? 'the buyer' }} for order {{ $quotation->number() }}, and lowers what they owe.
        </p>
    </div>
</div>
