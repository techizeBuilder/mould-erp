@extends('layouts.app')

@section('title', 'My Collections')
@section('breadcrumb', 'My Collections')

@use('App\Support\Money')

@section('content')
    <div class="max-w-3xl space-y-6">
        @if (! $employee)
            <div class="card p-5 text-sm text-slate-600">Your login isn't linked to an employee record, so no collections can be assigned to you. Ask HR to link it under HR → Employees.</div>
        @else
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Payments to collect</h2>
                        <p class="text-xs text-slate-500">At the customer's place, open the payment, ask for the code in their email, and enter it. Show them the green "Verified" screen before taking the money.</p>
                    </div>
                    <span class="badge bg-amber-100 text-amber-800">{{ $pending->count() }}</span>
                </div>
                @forelse ($pending as $c)
                    <a href="{{ route('my-collections.show', $c) }}" class="flex items-center justify-between gap-4 border-b border-slate-100 px-5 py-4 last:border-0 hover:bg-slate-50">
                        <div class="min-w-0">
                            <div class="font-semibold text-slate-800">{{ $c->ledger->name }}</div>
                            <div class="truncate text-xs text-slate-500">
                                Bill {{ $c->bill->reference ?: $c->bill->code }}
                                @if ($c->ledger->phone) · {{ $c->ledger->phone }}@endif
                                @if ($c->ledger->address) · {{ \Illuminate\Support\Str::limit($c->ledger->address, 60) }}@endif
                            </div>
                        </div>
                        <div class="shrink-0 text-right">
                            <div class="font-bold tabular-nums text-navy-900">₹{{ Money::format($c->amount) }}</div>
                            <span class="badge {{ $c->statusTone() }}">{{ $c->status() === 'verified' ? 'Verified – confirm payment' : 'Enter OTP' }}</span>
                        </div>
                    </a>
                @empty
                    <p class="px-5 py-6 text-center text-sm text-slate-500">Nothing to collect right now.</p>
                @endforelse
            </div>

            @if ($done->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Earlier</h2></div>
                    @foreach ($done as $c)
                        <a href="{{ route('my-collections.show', $c) }}" class="flex items-center justify-between gap-4 border-b border-slate-100 px-5 py-3 text-sm last:border-0 hover:bg-slate-50">
                            <span>{{ $c->ledger->name }} <span class="text-xs text-slate-500">· {{ $c->created_at->format('d M Y') }}</span></span>
                            <span class="flex items-center gap-3"><span class="tabular-nums">₹{{ Money::format($c->amount) }}</span><span class="badge {{ $c->statusTone() }}">{{ $c->statusLabel() }}</span></span>
                        </a>
                    @endforeach
                </div>
            @endif
        @endif
    </div>
@endsection
