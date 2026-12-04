@extends('layouts.app')

@section('title', 'Payment Collection')
@section('breadcrumb', 'Accounts / Money Entries / Collection '.$collection->bill->code)

@use('App\Support\Money')

{{-- The office view of a collection: sent and tracked here; only the employee enters the OTP, from My Collections. --}}
@section('content')
    @php $status = $collection->status(); $e = $collection->employee; @endphp
    <div class="max-w-2xl space-y-6">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Payment collection</h2>
                    <p class="text-xs text-slate-500">OTP emailed to {{ $collection->email }} on {{ $collection->created_at->format('d M Y, h:i A') }}@if ($collection->creator) by {{ $collection->creator->name }}@endif</p>
                </div>
                <span class="badge {{ $collection->statusTone() }}">{{ $collection->statusLabel() }}</span>
            </div>
            <dl class="grid gap-4 p-5 sm:grid-cols-2">
                <x-detail label="Customer">{{ $collection->ledger->name }}</x-detail>
                <x-detail label="Bill">{{ $collection->bill->code }}@if ($collection->bill->reference) · No. {{ $collection->bill->reference }}@endif</x-detail>
                <x-detail label="Collecting employee">{{ $e->name }} ({{ $e->code }})</x-detail>
                <x-detail label="Amount">₹{{ Money::format($collection->amount) }}</x-detail>
                @if ($status === 'sent')<x-detail label="Code valid till">{{ $collection->expires_at->format('d M Y, h:i A') }}</x-detail>@endif
                @if ($collection->attempts && ! $collection->verified_at)<x-detail label="Wrong codes entered">{{ $collection->attempts }} of {{ \App\Models\CollectionOtp::MAX_ATTEMPTS }}</x-detail>@endif
                @if ($collection->verified_at)<x-detail label="Verified by customer">{{ $collection->verified_at->format('d M Y, h:i A') }}</x-detail>@endif
                @if ($collection->receipt)
                    <x-detail label="Receipt">
                        <a href="{{ route('accounts.vouchers.show', $collection->receipt) }}" class="font-semibold text-brand-600 hover:underline">{{ $collection->receipt->code }}</a>
                        · {{ $collection->receipt->paymentModeLabel() }}
                    </x-detail>
                @endif
            </dl>

            <p class="border-t border-slate-200 px-5 py-3 text-sm text-slate-600">
                @switch($status)
                    @case('sent') Waiting for {{ $e->name }} to enter the customer's code under <strong>My Collections</strong> in their login. @break
                    @case('verified') The customer verified {{ $e->name }}. Waiting for them to confirm the money received. @break
                    @case('collected') Collected and recorded. @break
                    @case('locked') Too many wrong codes. Send a new OTP from Money Received if this is still to be collected. @break
                    @case('expired') The code expired. Send a new OTP from Money Received if this is still to be collected. @break
                    @default This OTP was cancelled.
                @endswitch
            </p>

            @if (in_array($status, ['sent', 'verified', 'locked'], true))
                <form method="POST" action="{{ route('accounts.collections.cancel', $collection) }}" class="border-t border-slate-200 px-5 py-3 text-right" data-confirm="Cancel this collection OTP?">
                    @csrf
                    <button class="text-xs font-semibold text-red-600 hover:underline">Cancel this OTP</button>
                </form>
            @endif
        </div>
        <a href="{{ route('accounts.vouchers.create', ['type' => 'receipt']) }}" class="inline-block text-sm font-semibold text-brand-600 hover:underline">← Back to money received</a>
    </div>
@endsection
