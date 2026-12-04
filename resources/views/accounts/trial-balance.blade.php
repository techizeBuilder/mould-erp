@extends('layouts.app')

@section('title', 'Balance Summary')
@section('breadcrumb', 'Accounts / Balance Summary')

@use('App\Support\Money')

@section('content')
    <div class="max-w-5xl space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-slate-600">Where your money stands on <strong>{{ $asOf->format('d M Y') }}</strong>.</p>
            <form method="GET" class="flex items-end gap-2 print:hidden">
                <input type="date" name="as_of" value="{{ $asOf->format('Y-m-d') }}" class="form-input w-auto" aria-label="As on date">
                <button class="btn btn-secondary">Show</button>
                <button type="button" onclick="window.print()" class="btn btn-secondary" title="Print" aria-label="Print"><x-icon name="printer" class="h-4 w-4" /></button>
            </form>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @php $canList = auth()->user()->canModule('accounts_vouchers', 'show'); @endphp
            @foreach ([
                ['Cash & bank', $cards['money'], 'Money you have right now', 'from-brand-600 to-indigo-600', null],
                ['To receive', $cards['receivable'], 'Customers still owe you', 'from-amber-500 to-orange-600', 'receivable'],
                ['To pay', $cards['payable'], 'You still owe suppliers', 'from-rose-500 to-pink-600', 'payable'],
                [$cards['profit'] >= 0 ? 'Profit so far' : 'Loss so far', abs($cards['profit']), 'Income minus expenses', $cards['profit'] >= 0 ? 'from-emerald-500 to-teal-600' : 'from-slate-500 to-slate-700', null],
            ] as [$label, $value, $hint, $gradient, $list])
                @php $link = $list && $canList ? route('accounts.bill-uploads.index', ['direction' => $list]) : null; @endphp
                <a @if ($link) href="{{ $link }}" @endif class="block rounded-xl bg-gradient-to-br {{ $gradient }} p-5 text-white shadow-lg {{ $link ? 'transition hover:-translate-y-0.5 hover:shadow-xl' : '' }}">
                    <div class="flex items-start justify-between gap-2">
                        <div class="text-[13px] font-semibold text-white/85">{{ $label }}</div>
                        @if ($list && ($newUploads[$list] ?? 0))
                            <span class="rounded-full bg-white/90 px-2 py-0.5 text-[11px] font-bold text-navy-900">{{ $newUploads[$list] }} new {{ str('bill')->plural($newUploads[$list]) }}</span>
                        @endif
                    </div>
                    <div class="mt-1 font-display text-2xl font-extrabold tabular-nums">₹{{ Money::format($value) }}</div>
                    <div class="mt-1 text-xs text-white/75">{{ $hint }}@if ($link) · <span class="underline">View list</span>@endif</div>
                </a>
            @endforeach
        </div>

        @forelse ($plain as $section)
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">{{ $section['title'] }}</h2>
                        <p class="text-xs text-slate-500">{{ $section['hint'] }}</p>
                    </div>
                </div>
                <table class="table-classic">
                    <tbody>
                    @foreach ($section['ledgers'] as $ledger)
                        @php $balance = $ledger->closing(); @endphp
                        <tr>
                            <td>
                                @module('accounts_ledgers', 'view')
                                    <a href="{{ route('accounts.ledgers.show', $ledger) }}" class="font-semibold text-slate-800 hover:text-brand-600 hover:underline">{{ $ledger->name }}</a>
                                @else
                                    <span class="font-semibold text-slate-800">{{ $ledger->name }}</span>
                                @endmodule
                                <div class="text-xs text-slate-500">{{ $ledger->groupLabel() }}</div>
                            </td>
                            <td class="text-right font-semibold whitespace-nowrap {{ $ledger->balanceTone($balance) }}">{{ $ledger->balanceText($balance) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @empty
            <div class="card p-10 text-center text-sm text-slate-500">Nothing recorded up to this date yet.</div>
        @endforelse

        {{-- The formal statement, for the accountant. --}}
        <details class="card" @if ($difference != 0) open @endif>
            <summary class="card-header cursor-pointer list-none">
                <div>
                    <h2 class="card-title">For your accountant: Trial Balance</h2>
                    <p class="text-xs text-slate-500">The same balances as debit / credit columns. Click to {{ $difference != 0 ? 'hide' : 'show' }}.</p>
                </div>
                <x-icon name="chevron-down" class="h-4 w-4 text-slate-500" />
            </summary>
            @if ($difference != 0)
                <div class="m-5 flex items-start gap-3 rounded-xl border border-amber-200 border-l-4 border-l-amber-600 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                    <x-icon name="alert" class="mt-0.5 h-4 w-4 shrink-0" />
                    <span>Debits and credits differ by <strong>₹{{ Money::format(abs($difference)) }}</strong>. Entries always balance, so check the starting balances entered on the accounts.</span>
                </div>
            @endif
            <div class="overflow-x-auto">
                <table class="table-classic">
                    <thead><tr><th>Account</th><th class="text-right">Debit (₹)</th><th class="text-right">Credit (₹)</th></tr></thead>
                    <tbody>
                    @foreach ($sections as $section)
                        <tr class="bg-slate-50/60"><td colspan="3" class="text-xs font-bold tracking-wide text-slate-600 uppercase">{{ $section['label'] }}</td></tr>
                        @foreach ($section['ledgers'] as $ledger)
                            @php $balance = $ledger->closing(); @endphp
                            <tr>
                                <td class="pl-8">{{ $ledger->name }}</td>
                                <td class="text-right tabular-nums whitespace-nowrap">{{ $balance > 0 ? Money::format($balance) : '' }}</td>
                                <td class="text-right tabular-nums whitespace-nowrap">{{ $balance < 0 ? Money::format(-$balance) : '' }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                    <tr class="font-bold text-navy-900">
                        <td>Total</td>
                        <td class="text-right tabular-nums whitespace-nowrap">{{ Money::format($debit) }}</td>
                        <td class="text-right tabular-nums whitespace-nowrap">{{ Money::format($credit) }}</td>
                    </tr>
                    </tbody>
                </table>
            </div>
        </details>
    </div>
@endsection
