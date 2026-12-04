@extends('layouts.app')

@section('title', 'Quality Check')
@section('breadcrumb', 'Quality Check')

@use('App\Models\Product')

@php
    $fmt = fn ($n) => number_format((float) $n);
    $pct = fn ($rej, $all) => $all > 0 ? round($rej * 100 / $all, 1) : 0;
    $keep = ['from' => $from->toDateString(), 'to' => $to->toDateString()];
@endphp

@section('content')
    <div class="space-y-6">
        {{-- One tab per type of product --}}
        <nav class="flex flex-wrap gap-1 rounded-lg bg-slate-100 p-1 text-sm">
            <a href="{{ route('quality.index', $keep) }}" class="rounded-md px-3 py-1.5 font-semibold {{ ! $type ? 'bg-white text-navy-900 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}">
                All @if ($pendingByType->sum())<span class="ml-1 rounded-full bg-amber-100 px-1.5 text-xs text-amber-800">{{ $fmt($pendingByType->sum()) }}</span>@endif
            </a>
            @foreach (Product::TYPES as $key => $label)
                <a href="{{ route('quality.index', ['type' => $key] + $keep) }}" class="rounded-md px-3 py-1.5 font-semibold {{ $type === $key ? 'bg-white text-navy-900 shadow-sm' : 'text-slate-600 hover:text-slate-900' }}">
                    {{ $label }} @if ($pendingByType[$key] ?? 0)<span class="ml-1 rounded-full bg-amber-100 px-1.5 text-xs text-amber-800">{{ $fmt($pendingByType[$key]) }}</span>@endif
                </a>
            @endforeach
        </nav>

        @if ($toPack > 0)
            <a href="{{ route('packaging.index') }}" class="flex items-center justify-between gap-3 rounded-xl bg-gradient-to-r from-teal-500 to-emerald-600 px-5 py-3 text-white shadow transition hover:-translate-y-0.5">
                <span class="flex items-center gap-2 font-semibold"><x-icon name="box" class="h-5 w-5" /> {{ $fmt($toPack) }} approved pieces are waiting for packing</span>
                <span class="text-sm font-bold">Go to Packaging →</span>
            </a>
        @endif

        {{-- Waiting for QC --}}
        <div class="card {{ $pending->isNotEmpty() ? 'border-amber-200' : '' }}">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Waiting for Quality Check @if ($type)· {{ Product::TYPES[$type] }}@endif</h2>
                    <p class="text-xs text-slate-500">Enter the semi-rejected (reusable) and rejected pieces; the rest are approved and go on to Packaging. Reusable pieces go into the product's "Reusable" stock in Inventory.</p>
                </div>
                <span class="badge bg-amber-100 text-amber-800">{{ $fmt($pending->sum('quantity')) }} pcs</span>
            </div>
            <div class="overflow-x-auto">
                <table class="table-classic">
                    <thead><tr><th>Produced</th><th>Product</th><th>Order</th><th class="text-right">Pieces</th><th class="w-28 text-right">Approved</th><th class="w-32 text-right">Semi-rejected<div class="text-[10px] font-normal normal-case">reusable</div></th><th class="w-28 text-right">Rejected</th><th>Reason (semi-rejected / rejected)</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($pending as $e)
                        <tr data-qc-row data-qty="{{ $e->quantity }}">
                            <td class="whitespace-nowrap text-sm">{{ $e->produced_on->format('d M') }}<div class="text-xs text-slate-500">{{ $e->shift?->name ?? '' }} · <span class="font-mono">{{ $e->machine->code }}</span></div></td>
                            <td><div class="text-sm font-semibold">{{ $e->product->name }}</div><div class="text-xs text-slate-500">{{ $e->typeLabel() }}</div></td>
                            <td class="font-mono text-xs">{{ $e->job?->salesOrder?->code ?? 'Stock' }}</td>
                            <td class="text-right font-semibold tabular-nums">{{ $fmt($e->quantity) }}</td>
                            @module('quality', 'create')
                                <td><input form="qc-{{ $e->id }}" name="approved_qty" type="number" min="0" max="{{ $e->quantity }}" step="1" value="{{ $e->quantity }}" required class="form-input text-right font-semibold text-emerald-700" data-approved aria-label="Approved"></td>
                                <td><input form="qc-{{ $e->id }}" name="semi_rejected_qty" type="number" min="0" max="{{ $e->quantity }}" step="1" value="0" class="form-input text-right text-amber-700" data-semi aria-label="Semi-rejected (reusable)"></td>
                                <td><input form="qc-{{ $e->id }}" name="rejected_qty" type="number" min="0" max="{{ $e->quantity }}" step="1" value="0" required class="form-input text-right text-red-700" data-rejected aria-label="Rejected"></td>
                                <td><input form="qc-{{ $e->id }}" name="reject_reason" maxlength="255" class="form-input" placeholder="e.g. black spots, thin wall" aria-label="Reason for semi-rejection or rejection"></td>
                                <td>
                                    <form method="POST" action="{{ route('quality.store', $e) }}" id="qc-{{ $e->id }}">
                                        @csrf
                                        <button class="btn btn-primary btn-sm whitespace-nowrap"><x-icon name="check" class="h-4 w-4" /> Save QC</button>
                                    </form>
                                </td>
                            @else
                                <td colspan="5" class="text-xs text-slate-500">Waiting</td>
                            @endmodule
                        </tr>
                    @empty
                        <tr><td colspan="9" class="py-8 text-center text-sm text-slate-500">Nothing waiting for Quality Check.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Results: date range --}}
        <form method="GET" class="flex flex-wrap items-end gap-2">
            @if ($type)<input type="hidden" name="type" value="{{ $type }}">@endif
            <div><label class="form-label" for="from">From</label><input id="from" type="date" name="from" value="{{ $from->toDateString() }}" class="form-input w-auto"></div>
            <div><label class="form-label" for="to">To</label><input id="to" type="date" name="to" value="{{ $to->toDateString() }}" class="form-input w-auto"></div>
            <button class="btn btn-secondary">Show</button>
        </form>

        {{-- Approved / rejected for each type of product, kept separate --}}
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach (Product::TYPES as $key => $label)
                @php $t = $totals->get($key); $a = (int) ($t->approved ?? 0); $r = (int) ($t->rejected ?? 0); $s = (int) ($t->semi ?? 0); @endphp
                @continue(! $t && $type !== $key)
                @continue($type && $type !== $key)
                <a href="{{ route('quality.index', ['type' => $key] + $keep) }}" class="card block p-5 transition hover:-translate-y-0.5 {{ $type === $key ? 'ring-2 ring-brand-500' : '' }}">
                    <div class="flex items-center justify-between">
                        <div class="font-semibold text-slate-800">{{ $label }}</div>
                        <div class="text-xs {{ $pct($r, $a + $s + $r) > 5 ? 'font-semibold text-red-700' : 'text-slate-500' }}">{{ $pct($r, $a + $s + $r) }}% rejected</div>
                    </div>
                    <div class="mt-3 grid grid-cols-3 gap-3">
                        <div><div class="text-xs text-slate-500">Approved</div><div class="font-display text-xl font-extrabold text-emerald-700">{{ $fmt($a) }}</div></div>
                        <div><div class="text-xs text-slate-500">Semi-rejected</div><div class="font-display text-xl font-extrabold text-amber-600">{{ $fmt($s) }}</div></div>
                        <div><div class="text-xs text-slate-500">Rejected</div><div class="font-display text-xl font-extrabold text-red-700">{{ $fmt($r) }}</div></div>
                    </div>
                </a>
            @endforeach
            @if ($totals->isEmpty())
                <div class="card p-6 text-sm text-slate-500 sm:col-span-2 lg:col-span-3">No quality checks between {{ $from->format('d M Y') }} and {{ $to->format('d M Y') }}.</div>
            @endif
        </div>

        @if ($byProduct->isNotEmpty())
            <div class="card">
                <div class="card-header"><h2 class="card-title">Product-wise, {{ $from->format('d M') }} – {{ $to->format('d M Y') }}</h2></div>
                <div class="overflow-x-auto">
                    <table class="table-classic">
                        <thead><tr><th>Type</th><th>Product</th><th class="text-right">Approved</th><th class="text-right">Semi-rejected</th><th class="text-right">Rejected</th><th class="text-right">Rejection %</th></tr></thead>
                        <tbody>
                        @foreach ($byProduct as $row)
                            <tr>
                                <td class="text-sm">{{ Product::TYPES[$row->product_type] ?? $row->product_type }}</td>
                                <td><span class="font-mono text-xs">{{ $row->product?->code }}</span> <span class="text-sm">{{ $row->product?->name }}</span></td>
                                <td class="text-right font-semibold tabular-nums text-emerald-700">{{ $fmt($row->approved) }}</td>
                                <td class="text-right font-semibold tabular-nums text-amber-600">{{ $fmt($row->semi) }}</td>
                                <td class="text-right font-semibold tabular-nums text-red-700">{{ $fmt($row->rejected) }}</td>
                                <td class="text-right tabular-nums">{{ $pct($row->rejected, $row->approved + $row->semi + $row->rejected) }}%</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h2 class="card-title">Recent checks</h2></div>
                <div class="overflow-x-auto">
                    <table class="table-classic">
                        <thead><tr><th>Checked</th><th>Product</th><th>Machine</th><th class="text-right">Approved</th><th class="text-right">Semi-rejected</th><th class="text-right">Rejected</th><th class="text-right">Packed</th><th>Reason</th><th>By</th></tr></thead>
                        <tbody>
                        @foreach ($recent as $qc)
                            <tr>
                                <td class="whitespace-nowrap text-sm">{{ $qc->checked_on->format('d M Y') }}</td>
                                <td class="text-sm">{{ $qc->product?->name }}</td>
                                <td class="font-mono text-xs">{{ $qc->entry?->machine?->code }}</td>
                                <td class="text-right tabular-nums text-emerald-700">{{ $fmt($qc->approved_qty) }}</td>
                                <td class="text-right tabular-nums {{ $qc->semi_rejected_qty ? 'text-amber-600' : 'text-slate-400' }}">{{ $fmt($qc->semi_rejected_qty) }}</td>
                                <td class="text-right tabular-nums {{ $qc->rejected_qty ? 'text-red-700' : 'text-slate-400' }}">{{ $fmt($qc->rejected_qty) }}</td>
                                <td class="text-right tabular-nums {{ $qc->toPack() ? 'text-amber-700' : 'text-slate-500' }}">{{ $fmt($qc->packed_qty) }}@if ($qc->toPack())<div class="text-[11px]">{{ $fmt($qc->toPack()) }} to pack</div>@endif</td>
                                <td class="text-sm text-slate-600">{{ $qc->reject_reason ?? '—' }}</td>
                                <td class="text-sm">{{ $qc->checker?->name }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
@endsection

@push('scripts')
<script>
    // Approved + semi-rejected + rejected always add up to the pieces produced.
    document.querySelectorAll('[data-qc-row]').forEach((row) => {
        const qty = parseInt(row.dataset.qty, 10), rej = row.querySelector('[data-rejected]'), semi = row.querySelector('[data-semi]'), ok = row.querySelector('[data-approved]');
        if (!rej) return;
        const n = (el) => parseInt(el.value || '0', 10) || 0;
        [rej, semi].forEach((el) => el.addEventListener('input', () => { ok.value = Math.max(0, qty - n(rej) - n(semi)); }));
        ok.addEventListener('input', () => { rej.value = Math.max(0, qty - n(ok) - n(semi)); });
    });
</script>
@endpush
