{{-- Sales: enquiries, quotations, follow-ups and orders in the period. Each block needs its own module right. --}}
@php
    $rs = fn ($v) => '₹'.\App\Support\Money::format($v, 0);
    $orderTones = ['draft' => 'bg-slate-100 text-slate-700', 'pending' => 'bg-amber-50 text-amber-700', 'approved' => 'bg-emerald-50 text-emerald-700', 'rejected' => 'bg-rose-50 text-rose-700', 'cancelled' => 'bg-slate-100 text-slate-500'];
@endphp

<div class="space-y-6">
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @isset($leads)
            @include('dashboard._stat', ['label' => 'New enquiries', 'value' => number_format($leads['new']), 'icon' => 'user-plus', 'tone' => 'from-brand-600 to-indigo-600',
                'hint' => $leads['won'].' won · '.$leads['lost'].' lost · '.$leads['open_total'].' open overall', 'href' => route('sales.leads.index')])
        @endisset
        @isset($quotations)
            @include('dashboard._stat', ['label' => 'Quotations sent', 'value' => $rs($quotations['value']), 'icon' => 'document', 'tone' => 'from-violet-600 to-fuchsia-600',
                'hint' => $quotations['count'].' '.\Illuminate\Support\Str::plural('quotation', $quotations['count']).' · '.$quotations['won_count'].' won for '.$rs($quotations['won_value']), 'href' => route('sales.quotations.index')])
        @endisset
        @isset($orders)
            @include('dashboard._stat', ['label' => 'Orders booked', 'value' => $rs($orders['value']), 'icon' => 'cart', 'tone' => 'from-emerald-500 to-teal-600',
                'hint' => $orders['count'].' '.\Illuminate\Support\Str::plural('order', $orders['count']).' · '.$rs($orders['approved_value']).' approved'])
            @include('dashboard._stat', ['label' => 'Awaiting approval', 'value' => number_format($orders['pending_approval']), 'icon' => 'shield', 'tone' => 'from-amber-500 to-orange-600',
                'hint' => 'All orders pending right now', 'href' => auth()->user()->canModule('orders_approval', 'show') ? route('orders.approval.index') : null])
        @endisset
        @isset($followups)
            @include('dashboard._stat', ['label' => 'Follow-ups overdue', 'value' => number_format($followups['overdue']), 'icon' => 'clock', 'tone' => 'from-rose-500 to-pink-600',
                'hint' => $followups['today'].' due today · '.$followups['done'].' done in period', 'href' => route('sales.followups.index')])
        @endisset
        @isset($quotations)
            @include('dashboard._stat', ['label' => 'Open quotations', 'value' => $rs($quotations['open_value']), 'icon' => 'refresh', 'tone' => 'from-sky-500 to-cyan-600',
                'hint' => $quotations['open_count'].' still in play (all dates)'])
        @endisset
        @isset($customers)
            @include('dashboard._stat', ['label' => 'New customers', 'value' => number_format($customers['new']), 'icon' => 'users', 'tone' => 'from-teal-500 to-emerald-600',
                'hint' => $customers['total'].' active customers in all'])
        @endisset
    </div>

    @isset($orders)
        @if (count($orders['trend']))
            @include('dashboard._trend', ['title' => 'Orders booked (value)', 'points' => $orders['trend'], 'money' => true])
        @endif
    @endisset

    <div class="grid gap-6 xl:grid-cols-3">
        @isset($orders)
            <div class="card card-emerald xl:col-span-2">
                <div class="card-header">
                    <h2 class="card-title">Latest sales orders</h2>
                    @if (auth()->user()->canModule('orders_sales', 'show'))
                        <a href="{{ route('orders.sales.index') }}" class="text-sm font-semibold text-brand-600 hover:underline">View all</a>
                    @endif
                </div>
                <div class="overflow-x-auto">
                    <table class="table-classic">
                        <thead><tr><th>Order</th><th>Date</th><th>Customer</th><th>Status</th><th class="text-right">Value</th></tr></thead>
                        <tbody>
                        @forelse ($orders['recent'] as $o)
                            <tr>
                                <td class="font-semibold">
                                    @if ($orders['can_open'])<a href="{{ route('orders.sales.show', $o) }}" class="text-brand-600 hover:underline">{{ $o->code }}</a>@else{{ $o->code }}@endif
                                </td>
                                <td class="whitespace-nowrap">{{ $o->order_date->format('d M') }}</td>
                                <td class="max-w-56 truncate">{{ $o->customer?->company_name ?? '—' }}</td>
                                <td><span class="badge {{ $orderTones[$o->status] ?? 'bg-slate-100 text-slate-700' }}">{{ \App\Models\SalesOrder::STATUSES[$o->status] ?? $o->status }}</span></td>
                                <td class="text-right font-semibold tabular-nums">{{ $rs($o->total) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-8 text-center text-slate-500">No orders in this period.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endisset

        <div class="space-y-6">
            @isset($leads)
                @if (count($leads['by_source']))
                    <div class="card card-blue">
                        <div class="card-header"><h2 class="card-title">Enquiries by source</h2></div>
                        @php $maxSource = max($leads['by_source']); @endphp
                        <ul class="space-y-2.5 p-5 text-sm">
                            @foreach ($leads['by_source'] as $source => $count)
                                <li>
                                    <div class="flex justify-between"><span class="text-slate-700">{{ \App\Models\Lead::SOURCES[$source] ?? ucfirst(str_replace('_', ' ', $source)) }}</span><span class="font-semibold tabular-nums">{{ $count }}</span></div>
                                    <div class="mt-1 h-1.5 rounded-full bg-slate-100"><div class="h-1.5 rounded-full bg-brand-500" style="width: {{ round($count / $maxSource * 100) }}%"></div></div>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @if (count($leads['by_status']))
                    <div class="card card-violet">
                        <div class="card-header"><h2 class="card-title">Enquiries by stage</h2></div>
                        <div class="flex flex-wrap gap-2 p-5">
                            @foreach (\App\Models\Lead::STATUSES as $status => $label)
                                @if (! empty($leads['by_status'][$status]))
                                    <span class="badge bg-slate-100 text-slate-700">{{ $label }} <span class="ml-1 font-bold">{{ $leads['by_status'][$status] }}</span></span>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endif
            @endisset

            @isset($orders)
                @if (count($orders['by_status']))
                    <div class="card card-amber">
                        <div class="card-header"><h2 class="card-title">Orders by status</h2></div>
                        <div class="flex flex-wrap gap-2 p-5">
                            @foreach (\App\Models\SalesOrder::STATUSES as $status => $label)
                                @if (! empty($orders['by_status'][$status]))
                                    <span class="badge {{ $orderTones[$status] }}">{{ $label }} <span class="ml-1 font-bold">{{ $orders['by_status'][$status] }}</span></span>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endif
            @endisset
        </div>
    </div>
</div>
