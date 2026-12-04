@extends('layouts.app')

@section('title', 'POS bills')
@section('breadcrumb', 'POS / Bills')

@use('App\Support\Money')

@section('content')
    <div class="space-y-4">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <form method="GET" class="flex flex-wrap items-end gap-2">
                <div><label class="form-label" for="from">From</label><input id="from" type="date" name="from" value="{{ $from->toDateString() }}" class="form-input w-auto"></div>
                <div><label class="form-label" for="to">To</label><input id="to" type="date" name="to" value="{{ $to->toDateString() }}" class="form-input w-auto"></div>
                <div><label class="form-label" for="q">Search</label><input id="q" name="q" value="{{ request('q') }}" class="form-input w-auto" placeholder="Bill no. or customer"></div>
                <button class="btn btn-secondary">Show</button>
            </form>
            @module('pos', 'create')<a href="{{ route('pos.index') }}" class="btn btn-primary"><x-icon name="plus" class="h-4 w-4" /> New bill</a>@endmodule
        </div>

        @php $pageDue = $bills->getCollection()->sum(fn ($b) => $dues->get($b->id, 0)); @endphp
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
            <div class="card px-4 py-3"><div class="text-xs text-slate-500">Bills on this page</div><div class="font-display text-xl font-extrabold">₹{{ Money::format($bills->getCollection()->sum('amount')) }}</div></div>
            <div class="card px-4 py-3"><div class="text-xs text-slate-500">Still due on them</div><div class="font-display text-xl font-extrabold {{ $pageDue > 0 ? 'text-amber-700' : 'text-emerald-700' }}">₹{{ Money::format($pageDue) }}</div></div>
        </div>

        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="table-classic">
                    <thead><tr><th>Bill</th><th>Customer</th><th>Order</th><th class="text-right">Amount (₹)</th><th>Payment</th><th>Gate pass</th><th>By</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($bills as $b)
                        @php $due = (float) $dues->get($b->id, 0); @endphp
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('pos.show', $b) }}" class="font-mono text-xs font-bold text-brand-600 hover:underline">{{ $b->code }}</a><div class="text-xs text-slate-500">{{ $b->voucher_date->format('d M Y') }}</div></td>
                            <td class="text-sm font-semibold">{{ $b->mainLedger?->name }}</td>
                            <td class="font-mono text-xs">{{ $b->salesOrder?->code ?? '—' }}</td>
                            <td class="text-right font-bold tabular-nums">{{ Money::format($b->amount) }}</td>
                            <td>
                                @if ($due > 0.5)
                                    <span class="badge bg-amber-100 text-amber-800">Pending · ₹{{ Money::format($due) }}</span>
                                @else
                                    <span class="badge bg-emerald-100 text-emerald-800">Paid{{ $b->pos_payment === 'pending' ? ' later' : '' }}</span>
                                @endif
                            </td>
                            <td>
                                @if ($b->dispatch)
                                    <span class="font-mono text-xs font-bold">{{ $b->dispatch->code }}</span>
                                    <span class="badge {{ $b->dispatch->statusTone() }}">{{ $b->dispatch->statusLabel() }}</span>
                                @else
                                    <span class="text-xs text-slate-400">None</span>
                                @endif
                            </td>
                            <td class="text-sm">{{ $b->creator?->name }}</td>
                            <td class="text-right"><a href="{{ route('pos.show', $b) }}" class="text-xs font-semibold text-brand-600 hover:underline">View / print</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-8 text-center text-sm text-slate-500">No POS bills in these dates.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if ($bills->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $bills->links() }}</div>@endif
        </div>
    </div>
@endsection
