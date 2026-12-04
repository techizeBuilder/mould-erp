{{-- What is waiting to be billed or paid, offered on a new entry. Expects $voucher, $suggestions (orders, bills, heading). --}}
@use('App\Support\Money')
@php
    $orders = $suggestions['orders'] ?? collect();
    $bills = $suggestions['bills'] ?? collect();
@endphp
@if ($orders->isNotEmpty() || $bills->isNotEmpty())
    <div class="card max-w-4xl border-amber-200">
        @if ($orders->isNotEmpty())
            <div class="card-header bg-amber-50/60">
                <div>
                    <h2 class="card-title">Orders waiting for a bill</h2>
                    <p class="text-xs text-slate-500">Approved sales orders not yet fully billed. Pick one to fill in the customer, products and rates.</p>
                </div>
                <span class="badge bg-amber-100 text-amber-800">{{ $orders->count() }}</span>
            </div>
            <div class="overflow-x-auto">
                <table class="table-classic">
                    <thead><tr><th>Order</th><th>Customer</th><th>Order date</th><th class="text-right">Order total</th><th class="text-right">Still to bill</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($orders as $row)
                        <tr>
                            <td class="font-mono text-xs font-semibold">{{ $row['order']->code }}@if ($row['order']->po_number)<div class="font-sans font-normal text-slate-500">PO {{ $row['order']->po_number }}</div>@endif</td>
                            <td>{{ $row['order']->customer?->company_name }}</td>
                            <td class="whitespace-nowrap">{{ $row['order']->order_date?->format('d M Y') }}</td>
                            <td class="text-right tabular-nums">₹{{ Money::format($row['order']->total) }}</td>
                            <td class="text-right font-semibold tabular-nums text-amber-700">₹{{ Money::format($row['remaining']) }}</td>
                            <td class="text-right"><a href="{{ route('accounts.vouchers.create', ['type' => 'sales', 'sales_order' => $row['order']->id]) }}" class="btn btn-secondary btn-sm whitespace-nowrap">Bill this</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($bills->isNotEmpty())
            <div class="card-header bg-amber-50/60">
                <div>
                    <h2 class="card-title">{{ $suggestions['heading'] }}</h2>
                    <p class="text-xs text-slate-500">Bills not yet fully {{ $voucher->type === 'receipt' ? 'received' : 'paid' }}, oldest first. Each party's past {{ $voucher->type === 'receipt' ? 'receipts' : 'payments' }} are counted against their oldest bills.</p>
                </div>
                <span class="badge bg-amber-100 text-amber-800">₹{{ Money::format($bills->sum('due')) }}</span>
            </div>
            <div class="overflow-x-auto">
                <table class="table-classic">
                    <thead><tr><th>Bill</th><th>{{ $voucher->type === 'receipt' ? 'Customer' : 'Supplier' }}</th><th>Bill date</th><th class="text-right">Bill amount</th><th class="text-right">Due</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($bills as $row)
                        @php $days = (int) $row['bill']->voucher_date->diffInDays(today()); @endphp
                        <tr>
                            <td class="font-mono text-xs font-semibold">{{ $row['bill']->code }}@if ($row['bill']->reference)<div class="font-sans font-normal text-slate-500">No. {{ $row['bill']->reference }}</div>@endif</td>
                            <td>{{ $row['party']->name }}</td>
                            <td class="whitespace-nowrap">{{ $row['bill']->voucher_date->format('d M Y') }} <span class="text-xs {{ $days > 30 ? 'text-red-600' : 'text-slate-500' }}">({{ $days }} d)</span></td>
                            <td class="text-right tabular-nums">₹{{ Money::format($row['bill']->amount) }}</td>
                            <td class="text-right font-semibold tabular-nums text-amber-700">₹{{ Money::format($row['due']) }}</td>
                            <td class="text-right">
                                <div class="flex justify-end gap-2">
                                    @if (isset($suggestions['employees']))
                                        <button type="button" class="btn btn-secondary btn-sm whitespace-nowrap" data-otp-toggle="{{ $row['bill']->id }}">Send OTP</button>
                                    @endif
                                    <a href="{{ route('accounts.vouchers.create', ['type' => $voucher->type, 'against' => $row['bill']->id]) }}" class="btn btn-secondary btn-sm whitespace-nowrap">{{ $voucher->type === 'receipt' ? 'Receive' : 'Pay' }}</a>
                                </div>
                                @if ($sent = ($suggestions['collections'] ?? collect())->get($row['bill']->id))
                                    <a href="{{ route('accounts.collections.show', $sent) }}" class="mt-1 inline-flex items-center gap-1 text-xs font-semibold hover:underline">
                                        <span class="badge {{ $sent->statusTone() }}">{{ $sent->statusLabel() }}</span> {{ $sent->employee->name }} · Details
                                    </a>
                                @endif
                            </td>
                        </tr>
                        @if (isset($suggestions['employees']))
                            @php $open = (int) old('bill_id') === $row['bill']->id; @endphp
                            <tr class="{{ $open ? '' : 'hidden' }} bg-slate-50" data-otp-row="{{ $row['bill']->id }}">
                                <td colspan="6">
                                    <form method="POST" action="{{ route('accounts.collections.store') }}" class="grid items-end gap-3 md:grid-cols-[1fr_1fr_9rem_auto]">
                                        @csrf
                                        <input type="hidden" name="bill_id" value="{{ $row['bill']->id }}">
                                        <div>
                                            <label class="form-label" for="otp-emp-{{ $row['bill']->id }}">Employee collecting <span class="text-red-600">*</span></label>
                                            <select id="otp-emp-{{ $row['bill']->id }}" name="employee_id" required class="form-input">
                                                <option value="">— Select employee —</option>
                                                @foreach ($suggestions['employees'] as $emp)
                                                    <option value="{{ $emp->id }}" @selected($open && (int) old('employee_id') === $emp->id) @disabled(! $emp->user_id)>{{ $emp->name }} ({{ $emp->code }}){{ $emp->designation ? ' – '.$emp->designation : '' }}{{ $emp->user_id ? '' : ' – no ERP login' }}</option>
                                                @endforeach
                                            </select>
                                            @if ($open) @error('employee_id') <p class="form-error">{{ $message }}</p> @enderror @endif
                                        </div>
                                        <div>
                                            <label class="form-label" for="otp-email-{{ $row['bill']->id }}">Customer's email <span class="text-red-600">*</span></label>
                                            <input id="otp-email-{{ $row['bill']->id }}" name="email" type="email" required class="form-input" value="{{ $open ? old('email') : $row['party']->email }}" placeholder="OTP is sent here">
                                            @if ($open) @error('email') <p class="form-error">{{ $message }}</p> @enderror @endif
                                        </div>
                                        <div>
                                            <label class="form-label" for="otp-amount-{{ $row['bill']->id }}">Amount (₹)</label>
                                            <input id="otp-amount-{{ $row['bill']->id }}" name="amount" type="number" min="0.01" step="0.01" max="{{ $row['due'] }}" required class="form-input text-right" value="{{ $open ? old('amount') : $row['due'] }}">
                                            @if ($open) @error('amount') <p class="form-error">{{ $message }}</p> @enderror @endif
                                        </div>
                                        <button class="btn btn-primary whitespace-nowrap">Send OTP by email</button>
                                        @if ($open) @error('bill_id') <p class="form-error md:col-span-4">{{ $message }}</p> @enderror @endif
                                        <p class="text-xs text-slate-500 md:col-span-4">The customer gets the employee's name and a 6-digit code. The employee sees this under My Collections in their login; at collection they enter the code the customer reads out, their screen shows "Verified", and they confirm the cash / UPI received.</p>
                                    </form>
                                </td>
                            </tr>
                        @endif
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    @push('scripts')
    <script>
        document.querySelectorAll('[data-otp-toggle]').forEach((btn) => btn.addEventListener('click', () => {
            const row = document.querySelector(`[data-otp-row="${btn.dataset.otpToggle}"]`);
            row.classList.toggle('hidden');
            if (!row.classList.contains('hidden')) row.querySelector('select')?.focus();
        }));
    </script>
    @endpush
@endif
