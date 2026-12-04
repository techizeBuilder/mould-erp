@extends('layouts.app')

@section('title', 'Collect Payment')
@section('breadcrumb', 'My Collections / '.$collection->ledger->name)

@use('App\Models\Voucher')
@use('App\Support\Money')

@section('content')
    @php $status = $collection->status(); $e = $collection->employee; @endphp
    <div class="mx-auto max-w-lg space-y-6">
        @if (in_array($status, ['verified', 'collected'], true))
            {{-- Shown to the customer on the employee's phone. --}}
            <div class="rounded-xl border-2 border-emerald-400 bg-emerald-50 p-6 text-center">
                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-emerald-500 text-white"><x-icon name="check" class="h-8 w-8" /></div>
                <div class="mt-3 text-2xl font-bold text-emerald-800">Verified</div>
                <div class="mt-1 text-sm text-emerald-900">{{ config('company.name') }} confirms</div>
                <div class="mt-3 text-xl font-bold text-navy-900">{{ $e->name }}</div>
                <div class="text-sm text-slate-600">{{ $e->code }}@if ($e->designation) · {{ $e->designation }}@endif</div>
                <div class="mt-3 text-sm text-slate-700">is authorised to collect</div>
                <div class="text-2xl font-bold tabular-nums text-navy-900">₹{{ Money::format($collection->amount) }}</div>
                <div class="text-sm text-slate-600">from {{ $collection->ledger->name }} · bill {{ $collection->bill->reference ?: $collection->bill->code }}</div>
                <div class="mt-2 text-xs text-slate-500">Verified {{ $collection->verified_at->format('d M Y, h:i A') }}</div>
            </div>
        @endif

        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">{{ $collection->ledger->name }}</h2>
                    <p class="text-xs text-slate-500">Bill {{ $collection->bill->reference ?: $collection->bill->code }} dated {{ $collection->bill->voucher_date->format('d M Y') }}</p>
                </div>
                <span class="badge {{ $collection->statusTone() }}">{{ $collection->statusLabel() }}</span>
            </div>
            <dl class="grid gap-4 p-5 sm:grid-cols-2">
                <x-detail label="Amount to collect">₹{{ Money::format($collection->amount) }}</x-detail>
                @if ($collection->ledger->phone)<x-detail label="Phone"><a href="tel:{{ $collection->ledger->phone }}" class="text-brand-600 hover:underline">{{ $collection->ledger->phone }}</a></x-detail>@endif
                @if ($collection->ledger->address)<x-detail label="Address" class="sm:col-span-2">{{ $collection->ledger->address }}</x-detail>@endif
                @if ($collection->receipt)<x-detail label="Receipt">{{ $collection->receipt->code }} · {{ $collection->receipt->paymentModeLabel() }}</x-detail>@endif
            </dl>

            @if ($status === 'sent')
                <form method="POST" action="{{ route('my-collections.verify', $collection) }}" class="border-t border-slate-200 p-5">
                    @csrf
                    <label for="code" class="form-label">Code the customer reads out <span class="text-red-600">*</span></label>
                    <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus
                           class="form-input text-center font-mono text-2xl tracking-[0.5em]" placeholder="••••••">
                    @error('code') <p class="form-error">{{ $message }}</p> @enderror
                    <p class="mt-2 text-xs text-slate-500">The customer has the 6-digit code in their email. Code valid till {{ $collection->expires_at->format('d M Y, h:i A') }}.</p>
                    <button class="btn btn-primary mt-4 w-full justify-center">Verify</button>
                </form>
            @elseif ($status === 'verified')
                <form method="POST" action="{{ route('my-collections.receive', $collection) }}" class="space-y-4 border-t border-slate-200 p-5" data-receive-form>
                    @csrf
                    <p class="text-sm font-semibold text-slate-700">After the customer pays ₹{{ Money::format($collection->amount) }}, confirm it here:</p>
                    <x-form.select name="payment_mode" label="Paid by" :options="Voucher::PAYMENT_MODES" placeholder="— Select —" required data-mode />
                    <div>
                        <label for="ledger_id" class="form-label">Received into <span class="text-red-600">*</span></label>
                        <select id="ledger_id" name="ledger_id" required class="form-input" data-account>
                            @foreach ($moneyAccounts as $account)
                                <option value="{{ $account->id }}" data-group="{{ $account->ledger_group }}" @selected((int) old('ledger_id') === $account->id)>{{ $account->name }}</option>
                            @endforeach
                        </select>
                        @error('ledger_id') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <x-form.input name="reference" label="UPI / UTR / cheque no." maxlength="60" hint="Not needed for cash." />
                    <button class="btn btn-primary w-full justify-center" data-confirm-click="Confirm ₹{{ Money::format($collection->amount) }} received from {{ $collection->ledger->name }}?">Confirm payment received</button>
                </form>
            @elseif (in_array($status, ['expired', 'locked', 'cancelled'], true))
                <p class="border-t border-slate-200 p-5 text-sm text-red-700">This code can't be used any more. Ask the office to send the customer a new OTP.</p>
            @endif
        </div>
        <a href="{{ route('my-collections.index') }}" class="inline-block text-sm font-semibold text-brand-600 hover:underline">← My collections</a>
    </div>
@endsection

@push('scripts')
<script>
    (() => {
        const form = document.querySelector('[data-receive-form]');
        if (!form) return;
        // Cash goes to a cash account, everything else to a bank account, unless picked otherwise.
        const mode = form.querySelector('[data-mode]'), account = form.querySelector('[data-account]');
        mode.addEventListener('change', () => {
            const want = mode.value === 'cash' ? 'cash' : 'bank';
            const match = [...account.options].find((o) => o.dataset.group === want);
            if (match) account.value = match.value;
        });
        form.addEventListener('submit', (e) => {
            const msg = form.querySelector('[data-confirm-click]').dataset.confirmClick;
            if (!confirm(msg)) e.preventDefault();
        });
    })();
</script>
@endpush
