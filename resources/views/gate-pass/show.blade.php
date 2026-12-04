@extends('layouts.app')

@section('title', 'Gate Pass '.$pass->code)
@section('breadcrumb', 'Gate Pass / '.$pass->code)

{{-- Opened by scanning the pass: check the vehicle and goods, then let them out. Built for a phone. --}}
@php
    $bill = $pass->voucher;
    $qty = fn ($q) => rtrim(rtrim(number_format((float) $q, 3), '0'), '.');
@endphp

@section('content')
    <div class="mx-auto max-w-2xl space-y-4">
        <a href="{{ route('gate-pass.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand-600 hover:underline"><x-icon name="chevron-left" class="h-4 w-4" /> All gate passes</a>

        {{-- The answer first, in colour: may these goods go? --}}
        @if ($pass->status === 'ready')
            <div class="rounded-xl bg-gradient-to-r from-amber-500 to-orange-600 p-5 text-white shadow-lg">
                <div class="text-sm font-semibold text-white/85">Gate pass {{ $pass->code }}</div>
                <div class="font-display text-2xl font-extrabold">Check, then allow exit</div>
                <div class="mt-1 text-sm text-white/90">Match the vehicle number and count the packages below.</div>
            </div>
        @elseif ($pass->status === 'exited')
            <div class="rounded-xl bg-gradient-to-r from-red-600 to-rose-700 p-5 text-white shadow-lg">
                <div class="text-sm font-semibold text-white/85">Gate pass {{ $pass->code }}</div>
                <div class="font-display text-2xl font-extrabold">ALREADY USED</div>
                <div class="mt-1 text-sm">These goods left on <strong>{{ $pass->exited_at->format('d M Y, h:i A') }}</strong>@if ($pass->exitedBy) (let out by {{ $pass->exitedBy->name }})@endif. Do not let goods out again on this pass.</div>
            </div>
        @else
            <div class="rounded-xl bg-gradient-to-r from-red-600 to-rose-700 p-5 text-white shadow-lg">
                <div class="text-sm font-semibold text-white/85">Gate pass {{ $pass->code }}</div>
                <div class="font-display text-2xl font-extrabold">CANCELLED — DO NOT LET OUT</div>
                @if ($pass->exit_note)<div class="mt-1 text-sm">{{ $pass->exit_note }}</div>@endif
            </div>
        @endif

        <div class="card">
            <div class="grid grid-cols-2 gap-4 p-5">
                <div class="col-span-2 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <div class="text-xs font-bold text-slate-500 uppercase">Vehicle</div>
                        @if ($pass->vehicle_number)
                            <div class="mt-1 inline-block rounded-lg border-[3px] border-slate-900 bg-yellow-50 px-3 py-1 font-mono text-3xl font-extrabold tracking-wider text-slate-900">{{ $pass->plateDisplay() }}</div>
                        @else
                            <div class="mt-1 text-lg font-bold text-slate-800">{{ $pass->modeLabel() }}</div>
                        @endif
                    </div>
                    <div class="text-right">
                        <div class="text-xs font-bold text-slate-500 uppercase">Packages</div>
                        <div class="font-display text-4xl font-extrabold text-navy-900 tabular-nums">{{ $pass->packages ?? '—' }}</div>
                    </div>
                </div>
                <div><div class="text-xs font-bold text-slate-500 uppercase">Customer</div><div class="font-semibold text-slate-800">{{ $pass->customer?->company_name ?? $bill?->mainLedger?->name ?? '—' }}</div></div>
                <div><div class="text-xs font-bold text-slate-500 uppercase">Bill</div><div class="font-mono font-semibold text-slate-800">{{ $bill?->code ?? '—' }}</div></div>
                <div><div class="text-xs font-bold text-slate-500 uppercase">Driver</div><div class="text-slate-800">{{ $pass->driver_name ?? '—' }}@if ($pass->driver_phone) · <a href="tel:{{ $pass->driver_phone }}" class="text-brand-600">{{ $pass->driver_phone }}</a>@endif</div></div>
                <div><div class="text-xs font-bold text-slate-500 uppercase">Goods leave by</div><div class="text-slate-800">{{ $pass->modeLabel() }}</div></div>
                @if ($pass->transporter_name || $pass->lr_number)
                    <div class="col-span-2"><div class="text-xs font-bold text-slate-500 uppercase">Transporter / LR</div><div class="text-slate-800">{{ collect([$pass->transporter_name, $pass->lr_number])->filter()->join(' · ') }}</div></div>
                @endif
                @if ($pass->note)<div class="col-span-2 rounded-lg bg-slate-50 px-3 py-2 text-sm"><span class="font-semibold">Note:</span> {{ $pass->note }}</div>@endif
                @if ($due > 0.5 && $pass->status === 'ready')
                    <div class="col-span-2 rounded-lg bg-amber-50 px-3 py-2 text-sm font-semibold text-amber-800">Payment pending on this bill: ₹{{ \App\Support\Money::format($due) }}. Check with the office if the goods may go before payment.</div>
                @endif
            </div>

            <div class="border-t border-slate-200">
                <table class="table-classic">
                    <thead><tr><th>Goods</th><th class="text-right">Qty</th><th class="text-right">Packs</th></tr></thead>
                    <tbody>
                    @forelse ($bill?->items ?? [] as $item)
                        @php $ppp = (int) ($item->product?->pieces_per_pack ?? 0); @endphp
                        <tr>
                            <td class="font-semibold text-slate-800">{{ $item->description }}</td>
                            <td class="text-right tabular-nums whitespace-nowrap">{{ $qty($item->quantity) }} {{ $item->unitLabel() }}</td>
                            <td class="text-right tabular-nums">{{ $item->product && $ppp > 0 ? (int) ceil((float) $item->quantity / $ppp) : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="py-6 text-center text-sm text-slate-500">The bill for this pass is no longer in the books.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($pass->status === 'ready')
            @module('gate_pass', 'edit')
                <form method="POST" action="{{ route('gate-pass.exit', $pass) }}" class="card space-y-3 p-5" data-confirm="Let {{ $pass->vehicle_number ? 'vehicle '.$pass->plateDisplay() : 'these goods' }} out now?">
                    @csrf
                    <input name="exit_note" maxlength="300" class="form-input" placeholder="Note (optional), e.g. 2 cartons short, sent back" aria-label="Exit note">
                    <button class="btn w-full justify-center bg-emerald-600 py-4 text-lg font-extrabold text-white shadow-lg hover:bg-emerald-700"><x-icon name="check" class="h-6 w-6" /> Allow exit</button>
                </form>
            @endmodule
        @endif

        <p class="text-center text-xs text-slate-400">Made {{ $pass->created_at->format('d M Y, h:i A') }}@if ($pass->creator) by {{ $pass->creator->name }}@endif · <a href="{{ route('gate-pass.print', $pass) }}" class="hover:underline">Print</a></p>
    </div>
@endsection
