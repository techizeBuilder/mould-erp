<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Mail\CollectionOtpMail;
use App\Models\CollectionOtp;
use App\Models\Employee;
use App\Support\BillsDue;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The office side of a cash / UPI collection: an admin or accountant sends the customer a one-time code naming
 * the employee who will collect, and tracks it. Only that employee enters the code, from their own login
 * (App\Http\Controllers\MyCollectionController).
 */
class CollectionController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'bill_id' => ['required', 'integer'],
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->where('status', 'active'),
                Rule::notIn(Employee::where('status', 'active')->whereNull('user_id')->pluck('id')->all())],
            'email' => ['required', 'email', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
        ], [
            'employee_id.required' => 'Select the employee who will collect.',
            'employee_id.exists' => 'Select an active employee.',
            'email.required' => "Enter the customer's email to send the OTP to.",
            'employee_id.not_in' => "This employee has no ERP login, so they can't enter the OTP. Link a login in HR → Employees first.",
        ], ['employee_id' => 'employee']);

        $due = BillsDue::unpaidBills('sales', PHP_INT_MAX)->first(fn ($r) => $r['bill']->id === (int) $data['bill_id']);
        if (! $due) {
            throw ValidationException::withMessages(['bill_id' => 'That bill has nothing left to collect.']);
        }
        if (round((float) $data['amount'], 2) > $due['due']) {
            throw ValidationException::withMessages(['amount' => 'The amount is more than the ₹'.Money::format($due['due']).' due on this bill.']);
        }

        // Only one live code per bill: sending again replaces the previous one.
        CollectionOtp::where('bill_id', $data['bill_id'])->open()->whereNull('verified_at')->update(['cancelled_at' => now()]);

        $collection = new CollectionOtp($data + ['ledger_id' => $due['party']->id]);
        $collection->created_by = $request->user()->id;
        $code = $collection->issueCode();
        $collection->save();

        try {
            Mail::to($data['email'])->send(new CollectionOtpMail($collection->load(['employee', 'bill', 'ledger']), $code));
        } catch (Throwable $e) {
            Log::error('Collection OTP mail failed', ['collection' => $collection->id, 'error' => $e->getMessage()]);
            $collection->delete();

            return back()->withInput()->with('error', "The OTP email couldn't be sent. Check the mail settings in .env and the email address, then try again.");
        }

        // Keep the customer's email on their account for next time.
        if (! $due['party']->email) {
            $due['party']->forceFill(['email' => $data['email']])->saveQuietly();
        }

        return redirect()->route('accounts.collections.show', $collection)
            ->with('success', "OTP sent to {$data['email']}. {$collection->employee->name} will see this under My Collections and enter the customer's code there when collecting.");
    }

    public function show(CollectionOtp $collection)
    {
        return view('accounts.collections.show', ['collection' => $collection->load(['employee', 'bill', 'ledger', 'receipt', 'creator:id,name'])]);
    }

    public function cancel(CollectionOtp $collection)
    {
        if (in_array($collection->status(), ['sent', 'verified', 'locked'], true)) {
            $collection->forceFill(['cancelled_at' => now()])->save();
        }

        return redirect()->route('accounts.vouchers.create', ['type' => 'receipt'])->with('success', 'Collection OTP cancelled.');
    }
}
