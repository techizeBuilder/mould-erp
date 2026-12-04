<?php

namespace App\Http\Controllers;

use App\Models\CollectionOtp;
use App\Models\Ledger;
use App\Models\Voucher;
use App\Support\VoucherLines;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The collecting employee's own screen. At the customer's place they enter the OTP the customer reads out;
 * the green "Verified" screen shows the customer whom they are paying; then the employee confirms how the
 * money was paid and the receipt is posted. Only the employee a collection is assigned to can open it.
 */
class MyCollectionController extends Controller
{
    public function index(Request $request)
    {
        $employee = $request->user()->employee;
        $all = $employee
            ? CollectionOtp::with(['bill:id,code,reference,voucher_date', 'ledger:id,name,phone,address'])->where('employee_id', $employee->id)->latest('id')->limit(100)->get()
            : collect();

        return view('my-collections.index', [
            'employee' => $employee,
            'pending' => $all->filter(fn (CollectionOtp $c) => in_array($c->status(), ['sent', 'verified'], true))->values(),
            'done' => $all->reject(fn (CollectionOtp $c) => in_array($c->status(), ['sent', 'verified'], true))->take(20)->values(),
        ]);
    }

    public function show(Request $request, CollectionOtp $collection)
    {
        $this->authorizeFor($request, $collection);

        return view('my-collections.show', [
            'collection' => $collection->load(['employee', 'bill', 'ledger', 'receipt']),
            'moneyAccounts' => Ledger::whereIn('ledger_group', ['cash', 'bank'])->where('status', 'active')->orderBy('ledger_group')->orderBy('name')->get(['id', 'name', 'ledger_group']),
        ]);
    }

    public function verify(Request $request, CollectionOtp $collection)
    {
        $this->authorizeFor($request, $collection);
        $request->validate(['code' => ['required', 'string', 'max:20']], ['code.required' => 'Enter the code the customer reads out.']);

        if ($collection->status() !== 'sent') {
            return back()->with('error', 'This code can no longer be used ('.$collection->statusLabel().'). Ask the office to send a new OTP.');
        }

        if (! $collection->checkCode($request->input('code'))) {
            $collection->increment('attempts');
            $left = CollectionOtp::MAX_ATTEMPTS - $collection->attempts;

            throw ValidationException::withMessages(['code' => $left > 0
                ? "Wrong code. $left ".str('try')->plural($left).' left.'
                : 'Wrong code. The code is now locked: ask the office to send a new OTP.']);
        }

        $collection->forceFill(['verified_at' => now()])->save();

        return redirect()->route('my-collections.show', $collection);
    }

    /** The employee confirms the money is in hand: posts a "Money Received" entry against the customer. */
    public function receive(Request $request, CollectionOtp $collection)
    {
        $this->authorizeFor($request, $collection);
        if ($collection->status() !== 'verified') {
            return back()->with('error', 'Verify the customer\'s OTP first.');
        }

        $data = $request->validate([
            'payment_mode' => ['required', Rule::in(array_keys(Voucher::PAYMENT_MODES))],
            'ledger_id' => ['required', 'integer', Rule::exists('ledgers', 'id')->whereIn('ledger_group', ['cash', 'bank'])->where('status', 'active')],
            'reference' => [Rule::requiredIf($request->input('payment_mode') !== 'cash'), 'nullable', 'string', 'max:60'],
        ], [
            'payment_mode.required' => 'How did the customer pay?',
            'ledger_id.required' => 'Where did the money go?',
            'reference.required' => 'Enter the UPI / UTR / cheque number.',
        ], ['ledger_id' => 'received into']);

        $collection->load(['employee', 'bill']);
        $bill = $collection->bill;

        DB::transaction(function () use ($request, $collection, $bill, $data) {
            $receipt = new Voucher([
                'voucher_date' => today(),
                'reference' => $data['reference'] ?: ($bill->reference ?: $bill->code),
                'narration' => 'Against bill '.($bill->reference ? "{$bill->reference} ({$bill->code})" : $bill->code)
                    .". Collected by {$collection->employee->name} ({$collection->employee->code}), verified by customer OTP",
                'main_ledger_id' => (int) $data['ledger_id'],
                'counter_ledger_id' => $collection->ledger_id,
                'payment_mode' => $data['payment_mode'],
            ]);
            $receipt->type = 'receipt';
            $receipt->created_by = $request->user()->id;
            $receipt->post(VoucherLines::simple((int) $data['ledger_id'], $collection->ledger_id, $collection->amount));

            $collection->forceFill(['receipt_id' => $receipt->id])->save();
        });

        return redirect()->route('my-collections.show', $collection)->with('success', 'Payment recorded. Thank the customer!');
    }

    /** Only the employee the collection is assigned to. */
    protected function authorizeFor(Request $request, CollectionOtp $collection): void
    {
        abort_unless($request->user()->employee && (int) $request->user()->employee->id === (int) $collection->employee_id, 403);
    }
}
