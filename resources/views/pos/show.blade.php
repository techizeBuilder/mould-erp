@extends('layouts.app')

@section('title', 'Bill '.$bill->code)
@section('breadcrumb', 'POS / Bill '.$bill->code)

@use('App\Support\Money')

@php
    $customer = $bill->mainLedger?->customer;
    $paid = $due <= 0.5;
@endphp

@section('content')
    <div class="mx-auto max-w-3xl space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2 print:hidden">
            <a href="{{ route('pos.index') }}" class="btn btn-primary"><x-icon name="plus" class="h-4 w-4" /> New bill</a>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('print.invoice', $bill) }}" class="btn btn-primary"><x-icon name="document" class="h-4 w-4" /> Tax Invoice</a>
                <button type="button" onclick="window.print()" class="btn btn-secondary"><x-icon name="printer" class="h-4 w-4" /> Print</button>
                @module('accounts_vouchers', 'view')<a href="{{ route('accounts.vouchers.show', $bill) }}" class="btn btn-secondary">In Accounts</a>@endmodule
                @if (! $paid)
                    @module('accounts_vouchers', 'create')<a href="{{ route('accounts.vouchers.create', ['type' => 'receipt', 'against' => $bill->id]) }}" class="btn bg-emerald-600 text-white hover:bg-emerald-700"><x-icon name="banknotes" class="h-4 w-4" /> Record payment</a>@endmodule
                @endif
                @module('pos', 'delete')
                    <form method="POST" action="{{ route('pos.destroy', $bill) }}" data-confirm="Cancel bill {{ $bill->code }}? Its products go back into stock and the bill{{ $bill->posReceipt ? ' and its payment' : '' }} are removed from Accounts.">
                        @csrf @method('DELETE')
                        <button class="btn border border-red-200 bg-white text-red-600 hover:bg-red-50">Cancel bill</button>
                    </form>
                @endmodule
            </div>
        </div>

        {{-- Dispatch & gate pass --}}
        @php $pass = $bill->dispatch; @endphp
        <div class="card card-amber print:hidden">
            <div class="card-header">
                <h2 class="card-title flex items-center gap-2">
                    <x-icon name="truck" class="h-5 w-5" /> {{ $pass ? 'Gate pass '.$pass->code : 'Dispatch & gate pass' }}
                </h2>
                @if ($pass)
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="badge {{ $pass->statusTone() }}">{{ $pass->statusLabel() }}</span>
                        @if ($pass->status !== 'cancelled')
                            <a href="{{ route('gate-pass.print', $pass) }}" target="_blank" class="btn btn-primary btn-sm"><x-icon name="printer" class="h-4 w-4" /> Print gate pass</a>
                        @endif
                    </div>
                @endif
            </div>

            @if ($pass)
                <dl class="grid gap-x-6 gap-y-3 p-5 text-sm sm:grid-cols-3">
                    <div><dt class="text-xs font-semibold text-slate-500">Goods leave by</dt><dd class="font-medium text-slate-800">{{ $pass->modeLabel() }}</dd></div>
                    <div><dt class="text-xs font-semibold text-slate-500">Vehicle</dt><dd class="font-mono font-bold text-slate-800">{{ $pass->plateDisplay() ?? '—' }}</dd></div>
                    <div><dt class="text-xs font-semibold text-slate-500">Packages</dt><dd class="font-medium text-slate-800">{{ $pass->packages ?? '—' }}</dd></div>
                    <div><dt class="text-xs font-semibold text-slate-500">Driver</dt><dd class="font-medium text-slate-800">{{ collect([$pass->driver_name, $pass->driver_phone])->filter()->join(' · ') ?: '—' }}</dd></div>
                    @if ($pass->transporter_name || $pass->lr_number)
                        <div><dt class="text-xs font-semibold text-slate-500">Transporter / LR</dt><dd class="font-medium text-slate-800">{{ collect([$pass->transporter_name, $pass->lr_number])->filter()->join(' · ') }}</dd></div>
                    @endif
                    <div><dt class="text-xs font-semibold text-slate-500">E-way bill</dt><dd class="font-mono text-slate-800">{{ $pass->eway_bill_number ?? '—' }}</dd></div>
                    @if ($pass->ship_to)<div class="sm:col-span-3"><dt class="text-xs font-semibold text-slate-500">Deliver to</dt><dd class="text-slate-800">{{ $pass->ship_to }}</dd></div>@endif
                    @if ($pass->status === 'exited')
                        <div class="rounded-lg bg-emerald-50 px-3 py-2 text-emerald-800 sm:col-span-3">
                            <x-icon name="check" class="-mt-0.5 mr-1 inline h-4 w-4" /> Left the gate on <strong>{{ $pass->exited_at->format('d M Y, h:i A') }}</strong>@if ($pass->exitedBy) · let out by {{ $pass->exitedBy->name }}@endif
                            @if ($pass->exit_note)<div class="text-xs">{{ $pass->exit_note }}</div>@endif
                        </div>
                    @elseif ($pass->status === 'cancelled')
                        <div class="rounded-lg bg-red-50 px-3 py-2 text-red-700 sm:col-span-3">Cancelled{{ $pass->exit_note ? ': '.$pass->exit_note : '' }}. The gate will not let goods out on it.</div>
                    @endif
                </dl>
            @elseif (! auth()->user()->canModule('pos', 'create'))
                <p class="p-5 text-sm text-slate-500">No gate pass has been made for this bill yet.</p>
            @endif

            {{-- Make one now, or change it while the goods are still inside. --}}
            @if ((! $pass || $pass->status === 'ready') && auth()->user()->canModule('pos', 'create'))
                <details class="border-t border-slate-100" @if (! $pass || $errors->any()) open @endif>
                    <summary class="cursor-pointer px-5 py-3 text-sm font-semibold text-brand-600">{{ $pass ? 'Change dispatch details' : 'Goods leaving? Make the gate pass' }}</summary>
                    <form method="POST" action="{{ route('pos.dispatch', $bill) }}" class="space-y-3 px-5 pb-5">
                        @csrf
                        @if ($errors->any())
                            <div class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800">@foreach ($errors->all() as $message)<div>{{ $message }}</div>@endforeach</div>
                        @endif
                        @include('pos._dispatch-fields', ['values' => $pass?->only(['mode', 'vehicle_number', 'driver_name', 'driver_phone', 'transporter_name', 'lr_number', 'eway_bill_number', 'packages', 'ship_to', 'note'])
                            ?? ['packages' => \App\Models\Dispatch::packagesFor($bill->items), 'ship_to' => $customer ? collect([$customer->deliveryAddress(), $customer->city, $customer->state])->filter()->unique()->join(', ') : null], 'idPrefix' => 'bill-d', 'ewayWarn' => (float) $bill->amount > \App\Models\Dispatch::EWAY_LIMIT])
                        <div class="flex justify-end"><button class="btn btn-primary"><x-icon name="check" class="h-4 w-4" /> {{ $pass ? 'Save changes' : 'Save gate pass' }}</button></div>
                    </form>
                </details>
            @endif
        </div>

        <div class="card relative overflow-hidden p-6 print:border-0 print:shadow-none">
            <div class="pointer-events-none absolute top-6 right-6 rotate-[-8deg] rounded-lg border-4 px-3 py-1 text-xl font-extrabold tracking-widest uppercase {{ $paid ? 'border-emerald-500 text-emerald-600' : 'border-amber-500 text-amber-600' }} opacity-80">
                {{ $paid ? 'Paid' : 'Payment pending' }}
            </div>

            <div class="flex flex-wrap justify-between gap-4 border-b border-slate-200 pb-4">
                <div class="flex items-start gap-3">
                    <img src="{{ \App\Support\Settings::logoUrl() }}" alt="" class="h-14 w-14 shrink-0 object-contain">
                    <div>
                    <div class="font-display text-2xl font-extrabold text-navy-900">{{ config('company.name') }}</div>
                    @if (config('company.tagline'))<div class="text-xs text-slate-500">{{ config('company.tagline') }}</div>@endif
                    @if (config('company.address'))<div class="max-w-xs text-sm whitespace-pre-line text-slate-600">{{ config('company.address') }}</div>@endif
                    <div class="text-sm text-slate-600">
                        @if (config('company.phone'))Ph: {{ config('company.phone') }}@endif
                        @if (config('company.gstin')) · GSTIN: {{ config('company.gstin') }}@endif
                    </div>
                    </div>
                </div>
                <div class="pr-40 text-sm sm:text-right">
                    <div class="text-xs font-bold tracking-wide text-slate-500 uppercase">Tax invoice</div>
                    <div class="font-mono text-lg font-bold text-navy-800">{{ $bill->code }}</div>
                    <div>Date: {{ $bill->voucher_date->format('d M Y') }}</div>
                    @if ($bill->salesOrder)<div>Order: {{ $bill->salesOrder->code }}@if ($bill->salesOrder->po_number) (PO {{ $bill->salesOrder->po_number }})@endif</div>@endif
                    @if ($bill->reference)<div>Ref: {{ $bill->reference }}</div>@endif
                </div>
            </div>

            <div class="grid gap-4 border-b border-slate-200 py-4 sm:grid-cols-2">
                <div>
                    <div class="text-xs font-bold tracking-wide text-slate-500 uppercase">Bill to</div>
                    <div class="font-semibold text-slate-800">{{ $customer?->company_name ?? $bill->mainLedger?->name }}</div>
                    @if ($customer)
                        <div class="text-sm text-slate-600">{{ collect([$customer->address, $customer->city, $customer->state])->filter()->join(', ') }}</div>
                        <div class="text-sm text-slate-600">{{ $customer->phone }}@if ($customer->gstin) · GSTIN {{ $customer->gstin }}@endif</div>
                    @endif
                </div>
                <div class="text-sm sm:text-right">
                    <div class="text-xs font-bold tracking-wide text-slate-500 uppercase">Payment</div>
                    @if ($bill->posReceipt)
                        <div>Paid at counter by {{ $bill->posReceipt->paymentModeLabel() ?? 'cash' }}</div>
                        <div class="text-slate-500">into {{ $bill->posReceipt->mainLedger?->name }} ({{ $bill->posReceipt->code }})</div>
                    @elseif ($paid)
                        <div>Paid</div>
                    @else
                        <div class="font-semibold text-amber-700">₹{{ Money::format($due) }} due</div>
                    @endif
                </div>
            </div>

            <table class="mt-4 w-full text-sm">
                <thead>
                <tr class="border-b border-slate-300 text-left text-xs text-slate-500 uppercase">
                    <th class="py-2">#</th><th class="py-2">Item</th><th class="py-2">HSN</th><th class="py-2 text-right">Qty</th><th class="py-2 text-right">Rate (₹)</th><th class="py-2 text-right">Amount (₹)</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($bill->items as $item)
                    <tr class="border-b border-slate-100 align-top">
                        <td class="py-2 text-slate-500">{{ $loop->iteration }}</td>
                        <td class="py-2"><div class="font-semibold text-slate-800">{{ $item->description }}</div>@if ($item->product_code)<div class="font-mono text-xs text-slate-400">{{ $item->product_code }}</div>@endif</td>
                        <td class="py-2 text-slate-600">{{ $item->hsn_code ?: '—' }}</td>
                        <td class="py-2 text-right tabular-nums whitespace-nowrap">{{ rtrim(rtrim(number_format((float) $item->quantity, 3), '0'), '.') }} {{ $item->unitLabel() }}</td>
                        <td class="py-2 text-right tabular-nums">{{ Money::format($item->rate) }}</td>
                        <td class="py-2 text-right font-semibold tabular-nums">{{ Money::format($item->amount) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            <div class="mt-4 flex justify-end">
                <dl class="w-full max-w-xs space-y-1 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">Amount before GST</dt><dd class="tabular-nums">{{ Money::format($bill->taxable_amount) }}</dd></div>
                    @if ($bill->is_interstate)
                        <div class="flex justify-between"><dt class="text-slate-500">IGST {{ (float) $bill->gst_rate }}%</dt><dd class="tabular-nums">{{ Money::format($gst['igst']) }}</dd></div>
                    @else
                        <div class="flex justify-between"><dt class="text-slate-500">CGST {{ (float) $bill->gst_rate / 2 }}%</dt><dd class="tabular-nums">{{ Money::format($gst['cgst']) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">SGST {{ (float) $bill->gst_rate / 2 }}%</dt><dd class="tabular-nums">{{ Money::format($gst['sgst']) }}</dd></div>
                    @endif
                    <div class="flex justify-between border-t border-slate-300 pt-1 text-lg font-extrabold text-navy-900"><dt>Total</dt><dd class="tabular-nums">₹{{ Money::format($bill->amount) }}</dd></div>
                </dl>
            </div>

            @if ($bill->narration)<p class="mt-4 text-sm text-slate-600">{{ $bill->narration }}</p>@endif
            @php $bank = array_filter(config('company.bank', [])); @endphp
            @if ($bank || config('company.upi') || config('company.invoice_terms'))
                <div class="mt-6 grid gap-4 border-t border-slate-200 pt-4 text-xs text-slate-600 sm:grid-cols-2">
                    @if ($bank || config('company.upi'))
                        <div>
                            <div class="mb-1 font-bold tracking-wide text-slate-500 uppercase">Bank details</div>
                            @if (! empty($bank['account_name']))<div>A/c name: {{ $bank['account_name'] }}</div>@endif
                            @if (! empty($bank['name']))<div>Bank: {{ $bank['name'] }}@if (! empty($bank['branch'])), {{ $bank['branch'] }}@endif</div>@endif
                            @if (! empty($bank['account_number']))<div>A/c no.: <span class="font-mono">{{ $bank['account_number'] }}</span></div>@endif
                            @if (! empty($bank['ifsc']))<div>IFSC: <span class="font-mono">{{ $bank['ifsc'] }}</span></div>@endif
                            @if (config('company.upi'))<div>UPI: <span class="font-mono">{{ config('company.upi') }}</span></div>@endif
                        </div>
                    @endif
                    @if (config('company.invoice_terms'))
                        <div>
                            <div class="mb-1 font-bold tracking-wide text-slate-500 uppercase">Terms</div>
                            <div class="whitespace-pre-line">{{ config('company.invoice_terms') }}</div>
                        </div>
                    @endif
                </div>
            @endif
            <div class="mt-8 flex justify-between text-xs text-slate-500">
                <span>Billed by {{ $bill->creator?->name }}</span>
                <span>For {{ config('company.name') }}</span>
            </div>
        </div>
    </div>
@endsection
