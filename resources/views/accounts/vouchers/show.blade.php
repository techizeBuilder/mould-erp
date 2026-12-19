@extends('layouts.app')

@section('title', $voucher->typeLabel().' '.$voucher->code)
@section('breadcrumb', 'Accounts / Money Entries / '.$voucher->code)

@use('App\Support\Money')
@use('App\Support\VoucherLines')

@section('content')
    <div class="max-w-3xl space-y-6">
        <div class="card">
            <div class="card-header flex-wrap">
                <div>
                    <div class="font-mono text-xs font-semibold text-navy-700">{{ $voucher->code }}</div>
                    <h2 class="card-title">{{ $voucher->typeLabel() }}</h2>
                </div>
                <div class="flex flex-wrap gap-2 print:hidden">
                    <button type="button" onclick="window.print()" class="btn btn-secondary"><x-icon name="printer" class="h-4 w-4" /> Print</button>
                    @if ($voucher->type === 'sales')
                        <a href="{{ route('print.invoice', $voucher) }}" class="btn btn-primary"><x-icon name="document" class="h-4 w-4" /> Tax Invoice</a>
                        @module('credit_notes', 'create')<a href="{{ route('documents.credit-notes.create', ['bill' => $voucher->id]) }}" class="btn btn-secondary">Credit note</a>@endmodule
                        @module('debit_notes', 'create')<a href="{{ route('documents.debit-notes.create', ['bill' => $voucher->id]) }}" class="btn btn-secondary">Debit note</a>@endmodule
                    @endif
                    @if ($voucher->tradeDocument)
                        @module($voucher->tradeDocument->module(), 'view')<a href="{{ $voucher->tradeDocument->routeTo('print') }}" class="btn btn-primary">{{ $voucher->tradeDocument->label() }} {{ $voucher->tradeDocument->number }}</a>@endmodule
                    @elseif ($voucher->isPos())
                        @php $posBill = $voucher->type === 'sales' ? $voucher : \App\Models\Voucher::where('pos_receipt_id', $voucher->id)->first(); @endphp
                        <span class="badge self-center bg-indigo-100 text-indigo-800">Made at POS{{ $voucher->type === 'sales' ? ' · '.($voucher->pos_payment === 'paid' ? 'paid at counter' : 'payment pending') : '' }}</span>
                        @if ($posBill)@module('pos', 'view')<a href="{{ route('pos.show', $posBill) }}" class="btn btn-secondary">POS bill {{ $posBill->code }}</a>@endmodule @endif
                    @else
                    @module('accounts_vouchers', 'edit')
                        <a href="{{ route('accounts.vouchers.edit', $voucher) }}" class="btn btn-secondary"><x-icon name="pencil" class="h-4 w-4" /> Edit</a>
                    @endmodule
                    @module('accounts_vouchers', 'delete')
                        <form method="POST" action="{{ route('accounts.vouchers.destroy', $voucher) }}" data-confirm="Delete entry {{ $voucher->code }}? Account balances will change.">
                            @csrf @method('DELETE')
                            <button class="btn border border-red-200 bg-white text-red-600 hover:bg-red-50"><x-icon name="trash" class="h-4 w-4" /> Delete</button>
                        </form>
                    @endmodule
                    @endif
                </div>
            </div>
            <div class="border-b border-slate-200 bg-emerald-50/40 px-5 py-4">
                <p class="text-lg font-semibold text-navy-900">{{ $voucher->summary() }}</p>
            </div>
            <dl class="grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-3">
                @if ($voucher->billForLabel())<x-detail label="Bill for">{{ $voucher->billForLabel() }}</x-detail>@endif
                @if ($voucher->billUpload)
                    <x-detail label="Bill photo">
                        <a href="{{ route('bill-upload.photo', $voucher->billUpload) }}" target="_blank" class="font-semibold text-brand-600 hover:underline">View photo</a>
                        <span class="text-xs text-slate-500">· uploaded {{ $voucher->billUpload->uploaded_at->format('d M Y, h:i A') }}</span>
                    </x-detail>
                @endif
                @if ($voucher->salesOrder)
                    <x-detail label="Sales order">
                        <span class="font-mono font-semibold">{{ $voucher->salesOrder->code }}</span>
                        @if ($voucher->salesOrder->po_number)<span class="text-xs text-slate-500">· PO {{ $voucher->salesOrder->po_number }}</span>@endif
                    </x-detail>
                @endif
                <x-detail label="Date">{{ $voucher->voucher_date->format('d M Y') }}</x-detail>
                <x-detail label="Reference">{{ $voucher->reference }}</x-detail>
                <x-detail label="Entered by">{{ $voucher->creator?->name }}</x-detail>
                @if ($voucher->paymentModeLabel())<x-detail label="Paid by">{{ $voucher->paymentModeLabel() }}</x-detail>@endif
                @if ($voucher->quotation)
                    <x-detail label="For order">
                        @module('sales_quotations', 'view')
                            <a href="{{ route('sales.quotations.show', $voucher->quotation) }}" class="font-semibold text-brand-600 hover:underline">{{ $voucher->quotation->number() }}</a>
                        @else
                            {{ $voucher->quotation->number() }}
                        @endmodule
                        @if ($voucher->quotation->po_number)<span class="text-xs text-slate-500">· PO {{ $voucher->quotation->po_number }}</span>@endif
                    </x-detail>
                @endif
                @if ($voucher->taxable_amount !== null)
                    <x-detail label="Amount before GST">₹{{ Money::format($voucher->taxable_amount) }}</x-detail>
                    <x-detail label="GST">{{ (float) $voucher->gst_rate }}% · {{ $voucher->is_interstate ? 'Other state (IGST)' : 'Within state (CGST + SGST)' }}</x-detail>
                @endif
                @if ($voucher->narration)<x-detail label="Note" class="sm:col-span-2 lg:col-span-3"><span class="whitespace-pre-line">{{ $voucher->narration }}</span></x-detail>@endif
            </dl>
            @if ($voucher->items->isNotEmpty())
                <div class="overflow-x-auto border-t border-slate-200">
                    <table class="table-classic">
                        <thead><tr><th>#</th><th>Item</th><th>HSN</th><th class="text-right">Qty</th><th class="text-right">Rate (₹)</th><th class="text-right">Amount (₹)</th></tr></thead>
                        <tbody>
                        @foreach ($voucher->items as $item)
                            <tr>
                                <td class="text-slate-500">{{ $loop->iteration }}</td>
                                <td>
                                    <div class="font-semibold text-slate-800">{{ $item->description }}</div>
                                    @if ($item->product_code)<div class="font-mono text-xs text-slate-500">{{ $item->product_code }}</div>@endif
                                </td>
                                <td class="font-mono text-xs">{{ $item->hsn_code }}</td>
                                <td class="text-right tabular-nums whitespace-nowrap">{{ rtrim(rtrim(number_format((float) $item->quantity, 3, '.', ''), '0'), '.') }} {{ $item->unitLabel() }}</td>
                                <td class="text-right tabular-nums">{{ rtrim(rtrim(number_format((float) $item->rate, 3, '.', ''), '0'), '.') }}</td>
                                <td class="text-right tabular-nums">{{ Money::format($item->amount) }}</td>
                            </tr>
                        @endforeach
                        <tr class="font-bold text-navy-900">
                            <td colspan="5" class="text-right">Amount before GST</td>
                            <td class="text-right tabular-nums">{{ Money::format($voucher->taxable_amount) }}</td>
                        </tr>
                        </tbody>
                    </table>
                </div>
            @endif
            <details class="border-t border-slate-200" @if ($voucher->type === 'journal') open @endif>
                <summary class="cursor-pointer px-5 py-3 text-sm font-semibold text-slate-600 hover:text-slate-800">For your accountant: debit / credit lines</summary>
            <div class="overflow-x-auto">
                <table class="table-classic">
                    <thead><tr><th>Account</th><th class="text-right">Debit (₹)</th><th class="text-right">Credit (₹)</th></tr></thead>
                    <tbody>
                    @foreach ($voucher->lines as $line)
                        <tr>
                            <td>
                                @module('accounts_ledgers', 'view')
                                    <a href="{{ route('accounts.ledgers.show', $line->ledger) }}" class="font-semibold text-slate-800 hover:text-brand-600 hover:underline">{{ $line->ledger->name }}</a>
                                @else
                                    <span class="font-semibold">{{ $line->ledger->name }}</span>
                                @endmodule
                            </td>
                            <td class="text-right tabular-nums whitespace-nowrap">{{ (float) $line->debit ? Money::format($line->debit) : '' }}</td>
                            <td class="text-right tabular-nums whitespace-nowrap">{{ (float) $line->credit ? Money::format($line->credit) : '' }}</td>
                        </tr>
                    @endforeach
                    <tr class="font-bold text-navy-900">
                        <td>Total</td>
                        <td class="text-right tabular-nums">{{ Money::format($voucher->amount) }}</td>
                        <td class="text-right tabular-nums">{{ Money::format($voucher->amount) }}</td>
                    </tr>
                    </tbody>
                </table>
            </div>
            </details>
        </div>
        <a href="{{ route('accounts.vouchers.index') }}" class="inline-block text-sm font-semibold text-brand-600 hover:underline print:hidden">← Back to money entries</a>
    </div>
@endsection
