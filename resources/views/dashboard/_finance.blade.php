{{-- Finance: bills and money movement in the period, balances as on its last day. Each block needs its own module right. --}}
@php $rs = fn ($v) => '₹'.\App\Support\Money::format($v, 0); @endphp

<div class="space-y-6">
    @isset($vouchers)
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @include('dashboard._stat', ['label' => 'Sales billed', 'value' => $rs($vouchers['sales']), 'icon' => 'document', 'tone' => 'from-emerald-500 to-teal-600'])
            @include('dashboard._stat', ['label' => 'Money received', 'value' => $rs($vouchers['receipt']), 'icon' => 'banknotes', 'tone' => 'from-brand-600 to-indigo-600'])
            @include('dashboard._stat', ['label' => 'Purchases billed', 'value' => $rs($vouchers['purchase']), 'icon' => 'truck', 'tone' => 'from-amber-500 to-orange-600'])
            @include('dashboard._stat', ['label' => 'Money paid', 'value' => $rs($vouchers['payment']), 'icon' => 'calculator', 'tone' => 'from-rose-500 to-pink-600',
                'hint' => 'Net cash flow '.($vouchers['receipt'] - $vouchers['payment'] < 0 ? '−' : '+').$rs(abs($vouchers['receipt'] - $vouchers['payment']))])
        </div>
    @endisset

    @isset($balances)
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ([
                ['Cash in hand', $balances['cash'], 'banknotes', 'text-emerald-600 bg-emerald-50'],
                ['Bank balance', $balances['bank'], 'calculator', 'text-brand-600 bg-brand-50'],
                ['Customers owe us', $balances['receivable'], 'users', 'text-amber-600 bg-amber-50'],
                ['We owe suppliers', $balances['payable'], 'truck', 'text-rose-600 bg-rose-50'],
            ] as [$label, $amount, $icon, $tone])
                <div class="card card-plain flex items-center gap-4 p-5">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl {{ $tone }}"><x-icon :name="$icon" /></div>
                    <div class="min-w-0">
                        <div class="text-[13px] font-semibold text-slate-500">{{ $label }}</div>
                        <div class="truncate font-display text-xl font-extrabold text-navy-900 tabular-nums">{{ $amount < 0 ? '−' : '' }}{{ $rs(abs($amount)) }}</div>
                        <div class="text-[11px] text-slate-400">as on {{ $to->format('d M Y') }}</div>
                    </div>
                </div>
            @endforeach
        </div>
    @endisset

    @isset($pos)
        <div class="card card-teal flex flex-wrap items-center justify-between gap-4 p-5">
            <div class="flex items-center gap-4">
                <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-teal-50 text-teal-600"><x-icon name="calculator" /></div>
                <div>
                    <div class="font-display font-bold text-navy-900">POS counter billing</div>
                    <div class="text-sm text-slate-500">{{ number_format($pos['bills']) }} {{ \Illuminate\Support\Str::plural('bill', $pos['bills']) }} for <span class="font-semibold text-slate-800 tabular-nums">{{ $rs($pos['total']) }}</span></div>
                </div>
            </div>
            <a href="{{ route('pos.index') }}" class="btn btn-secondary">Open POS</a>
        </div>
    @endisset

    @isset($vouchers)
        @if (count($vouchers['trend']))
            @include('dashboard._trend', ['title' => 'Sales billed', 'points' => $vouchers['trend'], 'money' => true])
        @endif

        <div class="grid gap-6 xl:grid-cols-3">
            <div class="card card-blue xl:col-span-2">
                <div class="card-header">
                    <h2 class="card-title">Latest money entries</h2>
                    <a href="{{ route('accounts.vouchers.index') }}" class="text-sm font-semibold text-brand-600 hover:underline">View all</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="table-classic">
                        <thead><tr><th>Entry</th><th>Date</th><th>Type</th><th>Account</th><th class="text-right">Amount</th></tr></thead>
                        <tbody>
                        @forelse ($vouchers['recent'] as $v)
                            <tr>
                                <td class="font-semibold">
                                    @if ($vouchers['can_open'])<a href="{{ route('accounts.vouchers.show', $v) }}" class="text-brand-600 hover:underline">{{ $v->code }}</a>@else{{ $v->code }}@endif
                                </td>
                                <td class="whitespace-nowrap">{{ $v->voucher_date->format('d M') }}</td>
                                <td>{{ \App\Models\Voucher::TYPES[$v->type]['label'] ?? ucfirst($v->type) }}</td>
                                <td class="max-w-56 truncate">{{ $v->counterLedger?->name ?? $v->mainLedger?->name ?? '—' }}</td>
                                <td class="text-right font-semibold tabular-nums">{{ $rs($v->amount) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-8 text-center text-slate-500">No entries in this period.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="space-y-6">
                <div class="card card-emerald">
                    <div class="card-header"><h2 class="card-title">Entries by type</h2></div>
                    <ul class="divide-y divide-slate-100 text-sm">
                        @foreach ($vouchers['by_type'] as $row)
                            <li class="flex items-center justify-between gap-3 px-5 py-2.5">
                                <span class="text-slate-700">{{ $row['label'] }} <span class="text-xs text-slate-400">× {{ $row['entries'] }}</span></span>
                                <span class="font-semibold text-slate-800 tabular-nums">{{ $rs($row['total']) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>

                @if (count($vouchers['receipt_modes']))
                    <div class="card card-violet">
                        <div class="card-header"><h2 class="card-title">Money received by mode</h2></div>
                        <ul class="divide-y divide-slate-100 text-sm">
                            @foreach ($vouchers['receipt_modes'] as $mode => $total)
                                <li class="flex items-center justify-between gap-3 px-5 py-2.5">
                                    <span class="text-slate-700">{{ \App\Models\Voucher::PAYMENT_MODES[$mode] ?? 'Not set' }}</span>
                                    <span class="font-semibold text-slate-800 tabular-nums">{{ $rs($total) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @isset($bills)
                    <div class="card card-amber">
                        <div class="card-header"><h2 class="card-title">Bill photos to review</h2></div>
                        <div class="grid grid-cols-2 divide-x divide-slate-100 text-center">
                            @foreach (['payable' => 'To pay', 'receivable' => 'To receive'] as $dir => $label)
                                <a href="{{ route('accounts.bill-uploads.index', $dir) }}" class="p-4 transition hover:bg-slate-50">
                                    <div class="font-display text-2xl font-extrabold text-navy-900 tabular-nums">{{ $bills[$dir] ?? 0 }}</div>
                                    <div class="text-xs font-semibold text-slate-500">{{ $label }}</div>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endisset
            </div>
        </div>
    @endisset

    @isset($balances)
        @if ($balances['top_debtors']->isNotEmpty())
            <div class="card card-amber">
                <div class="card-header">
                    <h2 class="card-title">Customers who owe the most</h2>
                    <span class="text-xs text-slate-500">as on {{ $to->format('d M Y') }}</span>
                </div>
                <ul class="divide-y divide-slate-100 text-sm">
                    @foreach ($balances['top_debtors'] as $ledger)
                        <li class="flex items-center justify-between gap-3 px-5 py-2.5">
                            @if ($balances['can_open'])
                                <a href="{{ route('accounts.ledgers.show', $ledger) }}" class="font-semibold text-slate-800 hover:text-brand-600 hover:underline">{{ $ledger->name }}</a>
                            @else
                                <span class="font-semibold text-slate-800">{{ $ledger->name }}</span>
                            @endif
                            <span class="font-semibold text-amber-700 tabular-nums">{{ $rs($ledger->closing()) }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    @endisset
</div>
