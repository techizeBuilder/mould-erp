<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\BillUpload;
use App\Models\Ledger;
use App\Support\BillReader;
use App\Support\BillsDue;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * "To receive" / "To pay": the bill photos uploaded at the gate for that side, to check and enter in the
 * books, and the bills already entered that are still unpaid.
 */
class BillReviewController extends Controller
{
    public function index(Request $request, string $direction)
    {
        abort_unless(array_key_exists($direction, BillUpload::DIRECTIONS), 404);
        $status = $request->query('status', 'open');

        $uploads = BillUpload::with(['uploader:id,name', 'ledger:id,name', 'voucher:id,code'])
            ->where('direction', $direction)
            ->when($status === 'open', fn ($q) => $q->whereIn('status', ['new', 'checked']))
            ->when(array_key_exists($status, BillUpload::STATUSES), fn ($q) => $q->where('status', $status))
            ->latest('uploaded_at')
            ->paginate(20)->withQueryString();

        return view('accounts.bill-uploads.index', [
            'direction' => $direction,
            'status' => $status,
            'uploads' => $uploads,
            'counts' => BillUpload::where('direction', $direction)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'unpaid' => BillsDue::unpaidBills($direction === 'payable' ? 'purchase' : 'sales', 50),
        ]);
    }

    public function edit(BillUpload $upload)
    {
        return view('accounts.bill-uploads.edit', [
            'upload' => $upload->load(['uploader:id,name', 'reviewer:id,name', 'voucher:id,code']),
            'parties' => $this->parties($upload->direction, $upload->ledger_id),
        ]);
    }

    public function update(Request $request, BillUpload $upload)
    {
        $data = $request->validate([
            'direction' => ['required', Rule::in(array_keys(BillUpload::DIRECTIONS))],
            'ledger_id' => ['nullable', 'integer', Rule::exists('ledgers', 'id')->whereIn('ledger_group', ['debtors', 'creditors'])],
            'party_name' => ['nullable', 'string', 'max:255'],
            'bill_number' => ['nullable', 'string', 'max:60'],
            'bill_date' => ['nullable', 'date'],
            'amount' => ['nullable', 'numeric', 'gt:0', 'max:999999999999'],
            'status' => ['required', Rule::in(array_keys(BillUpload::STATUSES))],
            'review_note' => [Rule::requiredIf($request->input('status') === 'rejected'), 'nullable', 'string', 'max:500'],
        ], ['review_note.required' => 'Say why the bill is rejected.'], ['ledger_id' => 'party']);

        $upload->fill($data);
        $upload->reviewed_by = $request->user()->id;
        $upload->reviewed_at = now();
        $upload->save();

        return redirect()->route('accounts.bill-uploads.index', ['direction' => $upload->direction])
            ->with('success', 'Bill photo #'.$upload->id.' updated ('.$upload->statusLabel().').');
    }

    /** Reads the photo with AI again, now, e.g. after it failed or the key was added later. */
    public function read(BillUpload $upload)
    {
        if (! BillReader::enabled()) {
            return back()->with('error', 'AI reading is off: switch on OpenAI and enter the API key in Administration → Settings.');
        }

        return BillReader::read($upload)
            ? back()->with('success', 'Bill photo #'.$upload->id.' read again. Check the details before saving.')
            : back()->with('error', 'Could not read bill photo #'.$upload->id.': '.$upload->ai_error);
    }

    /** Quick status change from the list. */
    public function status(Request $request, BillUpload $upload)
    {
        $data = $request->validate(['status' => ['required', Rule::in(['new', 'checked', 'rejected'])]]);
        $upload->forceFill(['status' => $data['status'], 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()])->save();

        return back()->with('success', 'Bill photo #'.$upload->id.' marked '.$upload->statusLabel().'.');
    }

    protected function parties(string $direction, ?int $keep)
    {
        return Ledger::where('ledger_group', $direction === 'payable' ? 'creditors' : 'debtors')
            ->where(fn ($q) => $q->where('status', 'active')->orWhere('id', $keep))
            ->orderBy('name')->get(['id', 'name']);
    }
}
