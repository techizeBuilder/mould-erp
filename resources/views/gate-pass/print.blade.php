@extends('layouts.app')

@section('title', 'Gate Pass '.$pass->code)
@section('breadcrumb', 'Gate Pass / '.$pass->code)

{{-- Two copies on one A4 sheet: one stays at the gate, one goes with the driver. No prices: the gate checks goods, not money. --}}
@php
    $bill = $pass->voucher;
    $qty = fn ($q) => rtrim(rtrim(number_format((float) $q, 3), '0'), '.');
@endphp

@section('content')
    <div class="mx-auto max-w-3xl space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2 print:hidden">
            @if ($bill)<a href="{{ route('pos.show', $bill) }}" class="btn btn-secondary">Back to bill {{ $bill->code }}</a>@else<span></span>@endif
            <button type="button" onclick="window.print()" class="btn btn-primary"><x-icon name="printer" class="h-4 w-4" /> Print</button>
        </div>

        @if ($pass->status === 'cancelled')
            <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 font-semibold text-red-700">This gate pass is cancelled. Do not use it.</div>
        @endif

        @foreach (['Gate copy', 'Driver copy'] as $copy)
            <div class="card p-5 print:break-inside-avoid print:p-0 {{ $loop->first ? '' : 'print:mt-6 print:border-t-2 print:border-dashed print:border-slate-400 print:pt-6' }}">
                <div class="flex items-start justify-between gap-4 border-b border-slate-300 pb-3">
                    <div class="flex items-start gap-3">
                        <img src="{{ \App\Support\Settings::logoUrl() }}" alt="" class="h-12 w-12 shrink-0 object-contain">
                        <div>
                            <div class="font-display text-xl font-extrabold text-navy-900">{{ config('company.name') }}</div>
                            @if (config('company.address'))<div class="max-w-xs text-xs whitespace-pre-line text-slate-600">{{ config('company.address') }}</div>@endif
                            @if (config('company.gstin'))<div class="text-xs text-slate-600">GSTIN: {{ config('company.gstin') }}</div>@endif
                        </div>
                    </div>
                    <div class="text-right">
                        <div class="text-xs font-bold tracking-widest text-slate-500 uppercase">Gate pass · {{ $copy }}</div>
                        <div class="font-mono text-2xl font-extrabold text-navy-900">{{ $pass->code }}</div>
                        <div class="text-xs text-slate-600">{{ $pass->created_at->format('d M Y, h:i A') }}</div>
                    </div>
                </div>

                <div class="grid grid-cols-[1fr_auto] gap-4 pt-3">
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                        <div><dt class="text-[11px] font-bold text-slate-500 uppercase">Bill</dt><dd class="font-mono font-semibold">{{ $bill?->code ?? '—' }}@if ($bill) · {{ $bill->voucher_date->format('d M Y') }}@endif</dd></div>
                        <div><dt class="text-[11px] font-bold text-slate-500 uppercase">Customer</dt><dd class="font-semibold">{{ $pass->customer?->company_name ?? $bill?->mainLedger?->name ?? '—' }}</dd></div>
                        <div><dt class="text-[11px] font-bold text-slate-500 uppercase">Goods leave by</dt><dd>{{ $pass->modeLabel() }}</dd></div>
                        <div><dt class="text-[11px] font-bold text-slate-500 uppercase">Vehicle no.</dt><dd class="font-mono text-lg font-extrabold">{{ $pass->plateDisplay() ?? '—' }}</dd></div>
                        <div><dt class="text-[11px] font-bold text-slate-500 uppercase">Driver</dt><dd>{{ collect([$pass->driver_name, $pass->driver_phone])->filter()->join(' · ') ?: '—' }}</dd></div>
                        <div><dt class="text-[11px] font-bold text-slate-500 uppercase">Packages</dt><dd class="text-lg font-extrabold">{{ $pass->packages ?? '—' }}</dd></div>
                        @if ($pass->transporter_name || $pass->lr_number)
                            <div><dt class="text-[11px] font-bold text-slate-500 uppercase">Transporter / LR</dt><dd>{{ collect([$pass->transporter_name, $pass->lr_number])->filter()->join(' · ') }}</dd></div>
                        @endif
                        @if ($pass->eway_bill_number)
                            <div><dt class="text-[11px] font-bold text-slate-500 uppercase">E-way bill</dt><dd class="font-mono">{{ $pass->eway_bill_number }}</dd></div>
                        @endif
                        @if ($pass->ship_to)<div class="col-span-2"><dt class="text-[11px] font-bold text-slate-500 uppercase">Deliver to</dt><dd class="text-xs">{{ $pass->ship_to }}</dd></div>@endif
                    </dl>
                    <div class="text-center">
                        <div class="h-28 w-28" data-qr data-url="{{ route('gate-pass.show', $pass) }}"></div>
                        <div class="mt-1 text-[10px] text-slate-500">Scan at the gate</div>
                    </div>
                </div>

                <table class="mt-3 w-full text-sm">
                    <thead><tr class="border-y border-slate-300 text-left text-[11px] text-slate-500 uppercase"><th class="py-1.5">#</th><th class="py-1.5">Item</th><th class="py-1.5 text-right">Qty</th><th class="py-1.5 text-right">Packs</th></tr></thead>
                    <tbody>
                    @foreach ($bill?->items ?? [] as $item)
                        @php $ppp = (int) ($item->product?->pieces_per_pack ?? 0); @endphp
                        <tr class="border-b border-slate-100">
                            <td class="py-1.5 text-slate-500">{{ $loop->iteration }}</td>
                            <td class="py-1.5 font-semibold">{{ $item->description }}@if ($item->product_code) <span class="font-mono text-xs font-normal text-slate-400">{{ $item->product_code }}</span>@endif</td>
                            <td class="py-1.5 text-right tabular-nums">{{ $qty($item->quantity) }} {{ $item->unitLabel() }}</td>
                            <td class="py-1.5 text-right tabular-nums">{{ $item->product && $ppp > 0 ? (int) ceil((float) $item->quantity / $ppp) : '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @if ($pass->note)<p class="mt-2 text-xs text-slate-600"><span class="font-semibold">Note:</span> {{ $pass->note }}</p>@endif

                <div class="mt-8 grid grid-cols-3 gap-6 text-center text-xs text-slate-600">
                    <div class="border-t border-slate-400 pt-1">Prepared by{{ $pass->creator ? ': '.$pass->creator->name : '' }}</div>
                    <div class="border-t border-slate-400 pt-1">Driver / receiver</div>
                    <div class="border-t border-slate-400 pt-1">Security (time out)</div>
                </div>
            </div>
        @endforeach
    </div>
@endsection

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcode-generator/1.4.4/qrcode.min.js"></script>
<script>
    (() => {
        document.querySelectorAll('[data-qr]').forEach((box) => {
            if (typeof qrcode === 'undefined') {
                box.innerHTML = '<p class="text-[10px] text-red-600">QR needs internet. Enter {{ $pass->code }} at the gate.</p>';
                return;
            }
            const qr = qrcode(0, 'M');
            qr.addData(box.dataset.url);
            qr.make();
            box.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 0, scalable: true });
        });
    })();
</script>
@endpush
