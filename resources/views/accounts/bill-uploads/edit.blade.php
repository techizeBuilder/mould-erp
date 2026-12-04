@extends('layouts.app')

@section('title', 'Bill Photo #'.$upload->id)
@section('breadcrumb', 'Accounts / '.$upload->directionLabel().' / Bill photo #'.$upload->id)

@use('App\Models\BillUpload')

@section('content')
    <div class="grid max-w-6xl gap-6 lg:grid-cols-2">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Photo</h2>
                    <p class="text-xs text-slate-500">Uploaded {{ $upload->uploaded_at->format('d M Y, h:i A') }}@if ($upload->uploader) by {{ $upload->uploader->name }}@endif</p>
                </div>
                <a href="{{ route('bill-upload.photo', $upload) }}" target="_blank" class="btn btn-secondary btn-sm">Open full size</a>
            </div>
            <div class="p-5">
                @if ($upload->isImage())
                    <img src="{{ route('bill-upload.photo', $upload) }}" alt="Bill photo" class="w-full rounded border border-slate-200 object-contain">
                @else
                    <a href="{{ route('bill-upload.photo', $upload) }}" target="_blank" class="font-semibold text-brand-600 hover:underline">Open the uploaded PDF ({{ $upload->original_name }})</a>
                @endif
                @if ($upload->note)<p class="mt-3 text-sm text-slate-600"><span class="font-semibold">Gate note:</span> {{ $upload->note }}</p>@endif
            </div>
        </div>

        {{-- What AI read from the photo: the form is pre-filled from it; this shows the rest for checking. --}}
        <div class="card card-violet lg:col-span-2 lg:order-last">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Read from photo</h2>
                    <p class="text-xs text-slate-500">
                        @switch($upload->ai_status)
                            @case('reading') Being read now. Refresh in a few seconds. @break
                            @case('done') Read {{ $upload->ai_read_at?->format('d M Y, h:i A') }}. The details on the right were filled in from it: check them against the photo. @break
                            @case('failed') Could not be read: {{ $upload->ai_error }} @break
                            @default AI reading was off when this was uploaded. Fill in the details by hand, or read it now.
                        @endswitch
                    </p>
                </div>
                @module('accounts_vouchers', 'edit')
                    @if (! $upload->voucher_id)
                        <form method="POST" action="{{ route('accounts.bill-uploads.read', $upload) }}" data-read-form>
                            @csrf
                            <button class="btn btn-secondary btn-sm whitespace-nowrap" data-read-btn><x-icon name="refresh" class="h-4 w-4" /> {{ $upload->ai_status === 'done' ? 'Read again' : 'Read now' }}</button>
                        </form>
                    @endif
                @endmodule
            </div>
            @if ($upload->ai_status === 'done' && ($ai = $upload->ai_data))
                @php $amt = fn ($v) => $v !== null ? '₹'.\App\Support\Money::format($v) : '—'; @endphp
                <div class="space-y-4 p-5 text-sm">
                    @if ($upload->ai_error)
                        <p class="rounded-lg bg-red-50 px-3 py-2 font-semibold text-red-700"><x-icon name="alert" class="-mt-0.5 mr-1 inline h-4 w-4" />{{ $upload->ai_error }}</p>
                    @endif
                    @if (($ai['confidence'] ?? null) === 'low' || ! empty($ai['remarks']))
                        <p class="rounded-lg bg-amber-50 px-3 py-2 text-amber-800">
                            @if (($ai['confidence'] ?? null) === 'low')<span class="font-semibold">Low confidence — check every figure.</span>@endif
                            {{ $ai['remarks'] ?? '' }}
                        </p>
                    @endif
                    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ([
                            'Document' => $ai['document_type'] ?? null,
                            'Seller' => trim(($ai['seller_name'] ?? '').(! empty($ai['seller_gstin']) ? ' · '.$ai['seller_gstin'] : '')),
                            'Buyer' => trim(($ai['buyer_name'] ?? '').(! empty($ai['buyer_gstin']) ? ' · '.$ai['buyer_gstin'] : '')),
                            'Bill no. / date' => trim(($ai['bill_number'] ?? '—').(! empty($ai['bill_date']) ? ' · '.\Carbon\Carbon::parse($ai['bill_date'])->format('d M Y') : '')),
                            'Before tax' => $amt($ai['taxable_amount'] ?? null),
                            'GST' => ($ai['igst'] ?? null) ? 'IGST '.$amt($ai['igst']) : 'CGST '.$amt($ai['cgst'] ?? null).' · SGST '.$amt($ai['sgst'] ?? null),
                            'Total' => $amt($ai['total_amount'] ?? null),
                            'Vehicle' => $ai['vehicle_number'] ?? null,
                        ] as $label => $value)
                            <div>
                                <dt class="text-xs font-semibold text-slate-500">{{ $label }}</dt>
                                <dd class="font-medium text-slate-800">{{ $value ?: '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    @if (! empty($ai['items']))
                        <div class="overflow-x-auto">
                            <table class="table-classic">
                                <thead><tr><th>Item</th><th class="text-right">Qty</th><th class="text-right">Rate</th><th class="text-right">Amount</th></tr></thead>
                                <tbody>
                                @foreach ($ai['items'] as $item)
                                    <tr>
                                        <td>{{ $item['description'] ?? '—' }}</td>
                                        <td class="text-right tabular-nums">{{ $item['quantity'] !== null ? rtrim(rtrim(number_format($item['quantity'], 3), '0'), '.') : '—' }} {{ $item['unit'] }}</td>
                                        <td class="text-right tabular-nums">{{ $amt($item['rate']) }}</td>
                                        <td class="text-right tabular-nums">{{ $amt($item['amount']) }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            @endif
        </div>

        <form method="POST" action="{{ route('accounts.bill-uploads.update', $upload) }}" class="card">
            @csrf @method('PUT')
            <div class="card-header">
                <h2 class="card-title">Details & status</h2>
                <span class="badge {{ $upload->statusTone() }}">{{ $upload->statusLabel() }}</span>
            </div>
            <div class="grid gap-5 p-5 sm:grid-cols-2">
                <x-form.select name="direction" label="Bill is" class="sm:col-span-2" :options="BillUpload::DIRECTIONS" :value="$upload->direction" required />
                <x-form.select name="ledger_id" label="Party account" class="sm:col-span-2" :options="$parties->pluck('name', 'id')->all()" :value="$upload->ledger_id" placeholder="— Not picked yet —"
                    hint="Supplier for a bill to pay, customer for a bill to receive." />
                <x-form.input name="party_name" label="Party name as written at the gate" class="sm:col-span-2" :value="$upload->party_name" maxlength="255" />
                <x-form.input name="bill_number" label="Bill no." :value="$upload->bill_number" maxlength="60" />
                <x-form.input name="bill_date" label="Bill date" type="date" :value="$upload->bill_date?->format('Y-m-d')" />
                <x-form.input name="amount" label="Amount (₹)" type="number" min="0.01" step="0.01" :value="$upload->amount !== null ? (float) $upload->amount : null" />
                <x-form.select name="status" label="Status" :options="BillUpload::STATUSES" :value="$upload->status" required />
                <div class="sm:col-span-2">
                    <label for="review_note" class="form-label">Note (required when rejecting)</label>
                    <textarea id="review_note" name="review_note" rows="2" maxlength="500" class="form-input">{{ old('review_note', $upload->review_note) }}</textarea>
                    @error('review_note') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                @if ($upload->voucher)
                    <p class="text-sm sm:col-span-2">Entered as <a href="{{ route('accounts.vouchers.show', $upload->voucher_id) }}" class="font-mono font-semibold text-brand-600 hover:underline">{{ $upload->voucher->code }}</a>.</p>
                @endif
                @if ($upload->reviewer)<p class="text-xs text-slate-500 sm:col-span-2">Last updated by {{ $upload->reviewer->name }} on {{ $upload->reviewed_at->format('d M Y, h:i A') }}.</p>@endif
            </div>
            <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 px-5 py-3">
                <a href="{{ route('accounts.bill-uploads.index', ['direction' => $upload->direction]) }}" class="btn btn-secondary">Back</a>
                @if (! $upload->voucher_id && $upload->status !== 'rejected')
                    @module('accounts_vouchers', 'create')
                        <a href="{{ route('accounts.vouchers.create', ['type' => $upload->voucherType(), 'upload' => $upload->id]) }}" class="btn btn-secondary">Enter in books</a>
                    @endmodule
                @endif
                <button class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
<script>
    document.querySelector('[data-read-form]')?.addEventListener('submit', (e) => {
        const btn = e.target.querySelector('[data-read-btn]');
        btn.disabled = true;
        btn.textContent = 'Reading the photo…';
    });
    @if ($upload->ai_status === 'reading')
        // Still being read after upload: look again shortly, unless someone has started typing.
        setTimeout(() => { if (!document.querySelector('form input:focus, form select:focus, form textarea:focus')) location.reload(); }, 6000);
    @endif
</script>
@endpush
