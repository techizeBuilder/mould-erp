@extends('layouts.app')

@php $title = $direction === 'payable' ? 'To Pay' : 'To Receive'; @endphp
@section('title', $title)
@section('breadcrumb', 'Accounts / Balance Summary / '.$title)

@use('App\Models\BillUpload')
@use('App\Support\Money')

@section('content')
    @php $billType = $direction === 'payable' ? 'purchase' : 'sales'; @endphp
    <div class="max-w-6xl space-y-6">
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('accounts.bill-uploads.index', ['direction' => 'receivable']) }}" class="btn {{ $direction === 'receivable' ? 'btn-primary' : 'btn-secondary' }}">To receive</a>
            <a href="{{ route('accounts.bill-uploads.index', ['direction' => 'payable']) }}" class="btn {{ $direction === 'payable' ? 'btn-primary' : 'btn-secondary' }}">To pay</a>
        </div>

        <div class="card">
            <div class="card-header flex-wrap">
                <div>
                    <h2 class="card-title">Bill photos from the gate</h2>
                    <p class="text-xs text-slate-500">{{ $direction === 'payable' ? 'Supplier bills we have to pay.' : 'Our sale bills the customer has to pay.' }} Read from the photo automatically; check each one, then enter it in the books.</p>
                </div>
                <div class="flex flex-wrap gap-1 text-xs">
                    @foreach (['open' => 'To do'] + BillUpload::STATUSES + ['all' => 'All'] as $key => $label)
                        @php $n = match ($key) { 'open' => ($counts['new'] ?? 0) + ($counts['checked'] ?? 0), 'all' => $counts->sum(), default => $counts[$key] ?? 0 }; @endphp
                        <a href="{{ route('accounts.bill-uploads.index', ['direction' => $direction, 'status' => $key]) }}"
                           class="rounded-full px-3 py-1 font-semibold {{ $status === $key ? 'bg-navy-900 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">{{ $label }} ({{ $n }})</a>
                    @endforeach
                </div>
            </div>
            <x-list.tools list="bill-uploads" />
            <div class="overflow-x-auto">
                <table class="table-classic">
                    <thead><tr><x-list.check-all list="bill-uploads" />
                        <th>Photo</th><th>Uploaded</th><th>Party</th><th>Bill no. / date</th><th class="text-right">Amount</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($uploads as $upload)
                        <tr>
                            <x-list.check list="bill-uploads" :id="$upload->id" />
                            <td>
                                <a href="{{ route('bill-upload.photo', $upload) }}" target="_blank" class="block h-14 w-14 overflow-hidden rounded border border-slate-200 bg-slate-50">
                                    @if ($upload->isImage())
                                        <img src="{{ route('bill-upload.photo', $upload) }}" alt="Bill #{{ $upload->id }}" loading="lazy" class="h-full w-full object-cover">
                                    @else
                                        <span class="flex h-full items-center justify-center text-xs font-bold text-slate-500">PDF</span>
                                    @endif
                                </a>
                            </td>
                            <td class="whitespace-nowrap">
                                {{ $upload->uploaded_at->format('d M Y') }}<div class="text-xs text-slate-500">{{ $upload->uploaded_at->format('h:i A') }} · {{ $upload->uploader?->name }}</div>
                            </td>
                            <td>{{ $upload->partyName() ?? '—' }}@if ($upload->note)<div class="max-w-xs truncate text-xs text-slate-500">{{ $upload->note }}</div>@endif</td>
                            <td class="whitespace-nowrap">{{ $upload->bill_number ?? '—' }}@if ($upload->bill_date)<div class="text-xs text-slate-500">{{ $upload->bill_date->format('d M Y') }}</div>@endif</td>
                            <td class="text-right tabular-nums">{{ $upload->amount ? '₹'.Money::format($upload->amount) : '—' }}</td>
                            <td>
                                <x-list.status list="bill-uploads" :record="$upload"><span class="badge {{ $upload->statusTone() }}">{{ $upload->statusLabel() }}</span></x-list.status>
                                @if ($ai = $upload->aiBadge())<div class="mt-1"><span class="badge {{ $ai[1] }}" @if ($upload->ai_error) title="{{ $upload->ai_error }}" @endif>{{ $ai[0] }}</span></div>@endif
                                @if ($upload->voucher)<div class="mt-1"><a href="{{ route('accounts.vouchers.show', $upload->voucher_id) }}" class="font-mono text-xs text-brand-600 hover:underline">{{ $upload->voucher->code }}</a></div>@endif
                                @if ($upload->status === 'rejected' && $upload->review_note)<div class="mt-1 max-w-[12rem] text-xs text-red-600">{{ $upload->review_note }}</div>@endif
                            </td>
                            <td class="text-right">
                                <div class="flex justify-end gap-2">
                                    @if (! $upload->voucher_id && $upload->status !== 'rejected')
                                        @module('accounts_vouchers', 'create')
                                            <a href="{{ route('accounts.vouchers.create', ['type' => $billType, 'upload' => $upload->id]) }}" class="btn btn-primary btn-sm whitespace-nowrap">Enter in books</a>
                                        @endmodule
                                    @endif
                                    @module('accounts_vouchers', 'edit')
                                        @if ($upload->status === 'new')
                                            <form method="POST" action="{{ route('accounts.bill-uploads.status', $upload) }}">
                                                @csrf <input type="hidden" name="status" value="checked">
                                                <button class="btn btn-secondary btn-sm whitespace-nowrap">Mark checked</button>
                                            </form>
                                        @endif
                                        <a href="{{ route('accounts.bill-uploads.edit', $upload) }}" class="btn btn-secondary btn-sm" title="Edit" aria-label="Edit"><x-icon name="pencil" class="h-4 w-4" /></a>
                                    @endmodule
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-8 text-center text-sm text-slate-500">No bill photos here.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if ($uploads->hasPages())<div class="border-t border-slate-200 px-5 py-3">{{ $uploads->links() }}</div>@endif
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">{{ $direction === 'payable' ? 'Bills we still have to pay' : 'Bills customers still have to pay' }}</h2>
                    <p class="text-xs text-slate-500">Entered in the books and not yet fully {{ $direction === 'payable' ? 'paid' : 'received' }}, oldest first.</p>
                </div>
                <span class="badge bg-amber-100 text-amber-800">₹{{ Money::format($unpaid->sum('due')) }}</span>
            </div>
            <div class="overflow-x-auto">
                <table class="table-classic">
                    <thead><tr><th>Bill</th><th>Party</th><th>Date</th><th class="text-right">Bill amount</th><th class="text-right">Due</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($unpaid as $row)
                        <tr>
                            <td><a href="{{ route('accounts.vouchers.show', $row['bill']->id) }}" class="font-mono text-xs font-semibold text-brand-600 hover:underline">{{ $row['bill']->code }}</a>@if ($row['bill']->reference)<div class="text-xs text-slate-500">No. {{ $row['bill']->reference }}</div>@endif</td>
                            <td>{{ $row['party']->name }}</td>
                            <td class="whitespace-nowrap">{{ $row['bill']->voucher_date->format('d M Y') }}</td>
                            <td class="text-right tabular-nums">₹{{ Money::format($row['bill']->amount) }}</td>
                            <td class="text-right font-semibold tabular-nums text-amber-700">₹{{ Money::format($row['due']) }}</td>
                            <td class="text-right">
                                <div class="flex justify-end gap-2">
                                    @module('accounts_vouchers', 'create')
                                        <a href="{{ route('accounts.vouchers.create', ['type' => $direction === 'payable' ? 'payment' : 'receipt', 'against' => $row['bill']->id]) }}" class="btn btn-secondary btn-sm">{{ $direction === 'payable' ? 'Pay' : 'Receive' }}</a>
                                    @endmodule
                                    @module('accounts_vouchers', 'edit')
                                        <a href="{{ route('accounts.vouchers.edit', $row['bill']->id) }}" class="btn btn-secondary btn-sm" title="Edit bill" aria-label="Edit bill"><x-icon name="pencil" class="h-4 w-4" /></a>
                                    @endmodule
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-8 text-center text-sm text-slate-500">Nothing outstanding.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
