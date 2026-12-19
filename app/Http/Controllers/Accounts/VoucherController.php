<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\BillUpload;
use App\Models\CollectionOtp;
use App\Models\Employee;
use App\Models\Ledger;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\Voucher;
use App\Models\VoucherItem;
use App\Support\BillsDue;
use App\Support\QuotationTotals;
use App\Support\VoucherLines;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class VoucherController extends Controller
{
    public function index(Request $request)
    {
        $filtered = Voucher::query()
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->type))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('voucher_date', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('voucher_date', '<=', $request->to))
            ->when($request->filled('ledger_id'), fn ($q) => $q->whereHas('lines', fn ($l) => $l->where('ledger_id', $request->ledger_id)))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->search.'%';
                $q->where(fn ($q) => $q->where('code', 'like', $term)->orWhere('reference', 'like', $term)->orWhere('narration', 'like', $term));
            });

        return view('accounts.vouchers.index', [
            'vouchers' => (clone $filtered)->with(['mainLedger:id,name', 'counterLedger:id,name', 'lines.ledger:id,name'])->latest('voucher_date')->latest('id')->paginate(25)->withQueryString(),
            'total' => (float) (clone $filtered)->sum('amount'),
            'ledgers' => Ledger::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(Voucher $voucher)
    {
        return view('accounts.vouchers.show', ['voucher' => $voucher->load(['lines.ledger', 'creator:id,name', 'items', 'salesOrder:id,code,po_number'])]);
    }

    public function create(Request $request)
    {
        $type = $request->input('type');
        abort_unless(array_key_exists($type, Voucher::TYPES), 404);

        $voucher = new Voucher(['voucher_date' => today()]);
        $voucher->type = $type;
        $itemRows = null;

        // A suggestion was picked: bill an approved sales order, or settle an open bill.
        if ($type === 'sales' && $request->filled('sales_order')) {
            $itemRows = $this->prefillFromOrder($voucher, SalesOrder::where('status', 'approved')->findOrFail($request->integer('sales_order')));
        } elseif (in_array($type, ['receipt', 'payment'], true) && $request->filled('against')) {
            $this->prefillFromBill($voucher, $request->integer('against'));
        }

        // Entering a bill photo uploaded at the gate: its details fill the bill and the photo is shown beside it.
        $upload = null;
        if (in_array($type, ['sales', 'purchase'], true) && $request->filled('upload')) {
            $upload = $this->openUpload($request->integer('upload'), $type);
            abort_unless($upload, 404);
            $voucher->main_ledger_id = $upload->ledger_id;
            $voucher->reference = $upload->bill_number;
            $voucher->voucher_date = $upload->bill_date ?? $voucher->voucher_date;
            $voucher->narration = trim('Bill photo #'.$upload->id.' uploaded '.$upload->uploaded_at->format('d M Y, h:i A').($upload->party_name ? " – {$upload->party_name}" : ''));
            $voucher->counter_ledger_id = Ledger::where('system_key', $type === 'purchase' ? 'purchase' : 'sales')->value('id');
        }

        return view('accounts.vouchers.form', $this->formData($request, $voucher, $itemRows) + ['nextCode' => Voucher::nextCode($type), 'upload' => $upload]);
    }

    public function store(Request $request)
    {
        $request->validate(['type' => ['required', Rule::in(array_keys(Voucher::TYPES))]]);

        $voucher = new Voucher;
        $voucher->type = $request->input('type');
        $voucher->created_by = $request->user()->id;
        $this->save($request, $voucher);

        return redirect()->route('accounts.vouchers.show', $voucher)->with('success', "{$voucher->typeLabel()} {$voucher->code} saved.");
    }

    public function edit(Request $request, Voucher $voucher)
    {
        if ($voucher->tradeDocument) {
            return $this->documentOnly($voucher);
        }
        if ($voucher->isPos()) {
            return $this->posOnly($voucher);
        }

        return view('accounts.vouchers.form', $this->formData($request, $voucher) + ['nextCode' => null]);
    }

    public function update(Request $request, Voucher $voucher)
    {
        if ($voucher->tradeDocument) {
            return $this->documentOnly($voucher);
        }
        if ($voucher->isPos()) {
            return $this->posOnly($voucher);
        }
        $this->save($request, $voucher);

        return redirect()->route('accounts.vouchers.show', $voucher)->with('success', "Entry {$voucher->code} updated.");
    }

    /** POS bills (and the money received with them) moved stock at the counter, so they are changed only from POS. */
    protected function posOnly(Voucher $voucher)
    {
        return redirect()->route('accounts.vouchers.show', $voucher)
            ->with('error', "{$voucher->code} was made at the POS counter. Cancel it from POS → Bills, which also puts its products back in stock.");
    }

    /** The entry behind a credit / debit note always matches the note, so it is changed or deleted only with it. */
    protected function documentOnly(Voucher $voucher)
    {
        $document = $voucher->tradeDocument;

        return redirect()->route('accounts.vouchers.show', $voucher)
            ->with('error', "{$voucher->code} belongs to {$document->label()} {$document->number}. Change or delete it there.");
    }

    public function destroy(Voucher $voucher)
    {
        if ($voucher->tradeDocument) {
            return $this->documentOnly($voucher);
        }
        if ($voucher->isPos()) {
            return $this->posOnly($voucher);
        }

        // A gate photo entered as this bill goes back on the to-do list.
        BillUpload::where('voucher_id', $voucher->id)->update(['voucher_id' => null, 'status' => 'checked']);
        $voucher->delete();

        return redirect()->route('accounts.vouchers.index')->with('success', "Entry {$voucher->code} deleted.");
    }

    /** Product Master search for a bill line, with what the line needs to fill itself in. */
    public function productSearch(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));
        $like = '%'.$term.'%';

        return response()->json(Product::where('status', 'active')
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->where('code', 'like', $like)->orWhere('name', 'like', $like)->orWhere('bill_name', 'like', $like)))
            ->orderBy('code')->limit(15)->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'title' => $p->bill_name ?: $p->name,
                'badge' => $p->typeLabel(),
                'meta' => collect([$p->code, $p->bill_name ? $p->name : null, $p->hsn_code ? "HSN {$p->hsn_code}" : null])->filter()->join(' · '),
                'description' => $p->bill_name ?: $p->name,
                'hsn_code' => $p->hsn_code,
                'unit' => $p->unit,
            ]));
    }

    /** Fills a new sale bill from an approved sales order and returns its item lines. */
    protected function prefillFromOrder(Voucher $voucher, SalesOrder $order): array
    {
        $order->load('customer');
        $voucher->main_ledger_id = Ledger::syncCustomer($order->customer)->id;
        $voucher->counter_ledger_id = Ledger::where('system_key', 'sales')->value('id');
        $voucher->bill_for = 'products';
        $voucher->sales_order_id = $order->id;
        $voucher->gst_rate = in_array((int) $order->gst_percent, Voucher::GST_RATES, true) ? (int) $order->gst_percent : 18;
        $voucher->narration = "Bill for order {$order->code}".($order->po_number ? " (PO {$order->po_number})" : '');

        return BillsDue::linesForOrder($order);
    }

    /** Fills a new receipt / payment with the party and the amount still due on one of their bills. */
    protected function prefillFromBill(Voucher $voucher, int $billId): void
    {
        $billType = $voucher->type === 'receipt' ? 'sales' : 'purchase';
        $row = BillsDue::unpaidBills($billType, PHP_INT_MAX)->first(fn ($r) => $r['bill']->id === $billId);
        abort_unless($row, 404);

        $bill = $row['bill'];
        $voucher->counter_ledger_id = $bill->main_ledger_id;
        $voucher->amount = $row['due'];
        $voucher->reference = $bill->reference ?: $bill->code;
        $voucher->narration = 'Against bill '.($bill->reference ? "{$bill->reference} ({$bill->code})" : $bill->code).' dated '.$bill->voucher_date->format('d M Y');
    }

    /** Suggestions shown above a new entry's form: what is waiting to be billed or paid. */
    protected function suggestions(Voucher $voucher): array
    {
        if ($voucher->exists) {
            return [];
        }

        return match ($voucher->type) {
            'sales' => ['orders' => BillsDue::ordersToBill(), 'bills' => collect()],
            'receipt' => ['orders' => collect(), 'bills' => $bills = BillsDue::unpaidBills('sales'), 'heading' => 'Money due from customers',
                // Collection by an employee, checked with an OTP mailed to the customer.
                'employees' => Employee::where('status', 'active')->orderBy('name')->get(['id', 'code', 'name', 'designation', 'user_id']),
                'collections' => CollectionOtp::with('employee:id,name')->open()->whereIn('bill_id', $bills->pluck('bill.id'))->latest('id')->get()->unique('bill_id')->keyBy('bill_id')],
            'payment' => ['orders' => collect(), 'bills' => BillsDue::unpaidBills('purchase'), 'heading' => 'Bills due to suppliers'],
            default => [],
        };
    }

    protected function formData(Request $request, Voucher $voucher, ?array $itemRows = null): array
    {
        // Inactive ledgers aren't offered, except one this voucher already uses.
        $used = $voucher->exists ? $voucher->lines()->pluck('ledger_id')->all() : [];
        $ledgers = Ledger::where(fn ($q) => $q->where('status', 'active')->orWhereIn('id', $used))->orderBy('name')->get(['id', 'name', 'ledger_group']);
        $forField = fn (string $field) => $ledgers->whereIn('ledger_group', Voucher::allowedGroups($voucher->type, $field));

        return [
            'voucher' => $voucher,
            'ledgers' => $ledgers,
            'mainLedgers' => $forField('main'),
            'counterLedgers' => $forField('counter'),
            'rows' => $request->old('lines', $voucher->exists && $voucher->type === 'journal'
                ? $voucher->lines->map(fn ($l) => ['ledger_id' => $l->ledger_id, 'debit' => (float) $l->debit ?: null, 'credit' => (float) $l->credit ?: null])->all()
                : [[], []]),
            'itemRows' => $request->old('items', $itemRows ?? ($voucher->exists ? $voucher->items->map->toFormRow()->all() : []) ?: [[]]),
            'suggestions' => $this->suggestions($voucher),
            'salesOrder' => $voucher->sales_order_id ? SalesOrder::find($voucher->sales_order_id, ['id', 'code', 'po_number']) : null,
        ];
    }

    protected function save(Request $request, Voucher $voucher): void
    {
        $request->validate([
            'voucher_date' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:60'],
            'narration' => ['nullable', 'string', 'max:500'],
        ], [], ['voucher_date' => 'date']);

        $voucher->fill($request->only(['voucher_date', 'reference', 'narration']));
        // How the money moved (cash, UPI, cheque…), for money received / paid.
        $voucher->payment_mode = in_array($voucher->type, ['receipt', 'payment'], true) && array_key_exists($request->input('payment_mode'), Voucher::PAYMENT_MODES)
            ? $request->input('payment_mode') : null;

        $items = null;
        $lines = match ($voucher->type) {
            'journal' => $this->journalLines($request, $voucher),
            'sales', 'purchase' => $this->gstLines($request, $voucher, $items),
            default => $this->simpleLines($request, $voucher),
        };

        $upload = ! $voucher->exists && $request->filled('bill_upload_id') ? $this->openUpload($request->integer('bill_upload_id'), $voucher->type) : null;

        DB::transaction(function () use ($voucher, $lines, $items, $upload, $request) {
            $voucher->post($lines, $voucher->isBill() ? round((float) $voucher->taxable_amount + VoucherLines::gst($voucher->taxable_amount, $voucher->gst_rate, $voucher->is_interstate)['tax'] + (float) $voucher->round_off, 2) : null);
            if ($items !== null) {
                $voucher->items()->delete();
                $voucher->items()->createMany($items);
            }
            // The gate photo is now in the books.
            $upload?->forceFill([
                'voucher_id' => $voucher->id, 'status' => 'entered', 'ledger_id' => $voucher->main_ledger_id,
                'bill_number' => $voucher->reference ?? $upload->bill_number, 'bill_date' => $voucher->voucher_date, 'amount' => $voucher->amount,
                'reviewed_by' => $request->user()->id, 'reviewed_at' => now(),
            ])->save();
        });
    }

    /** An uploaded bill photo not yet entered, of the side this bill type belongs to. */
    protected function openUpload(int $id, string $type): ?BillUpload
    {
        return BillUpload::whereKey($id)->whereNull('voucher_id')->where('status', '!=', 'rejected')
            ->where('direction', $type === 'purchase' ? 'payable' : 'receivable')->first();
    }

    /** Receipt: Dr money account, Cr party. Payment: Dr party, Cr money account. Contra: Dr to, Cr from. */
    protected function simpleLines(Request $request, Voucher $voucher): array
    {
        $this->validateLedgers($request, $voucher);
        $request->validate(['amount' => ['required', 'numeric', 'gt:0', 'max:999999999999']]);

        $main = $request->integer('main_ledger_id');
        $counter = $request->integer('counter_ledger_id');
        $voucher->fill(['main_ledger_id' => $main, 'counter_ledger_id' => $counter, 'taxable_amount' => null, 'gst_rate' => null, 'is_interstate' => false]);

        return $voucher->type === 'payment'
            ? VoucherLines::simple($counter, $main, $request->input('amount'))
            : VoucherLines::simple($main, $counter, $request->input('amount'));
    }

    /** Sale / purchase bill: the item lines add up to the amount before GST. $items gets the lines to save. */
    protected function gstLines(Request $request, Voucher $voucher, ?array &$items): array
    {
        $this->validateLedgers($request, $voucher);
        $request->validate([
            'bill_for' => ['required', Rule::in(array_keys(Voucher::BILL_FOR[$voucher->type]))],
            'sales_order_id' => ['nullable', 'integer', Rule::exists('sales_orders', 'id')->where('status', 'approved')],
            'gst_rate' => ['required', 'numeric', Rule::in(Voucher::GST_RATES)],
            'is_interstate' => ['required', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer', 'exists:products,id'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.detail' => ['nullable', 'string', 'max:500'],
            'items.*.hsn_code' => ['nullable', 'string', 'max:20'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'items.*.unit' => ['required', Rule::in(array_keys(VoucherItem::UNITS))],
            'items.*.rate' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ], [
            'bill_for.required' => 'Select what this bill is for.',
            'items.required' => 'Add at least one item.',
            'items.*.description.required' => 'Pick a product or describe the item.',
        ], ['bill_for' => 'bill for', 'gst_rate' => 'GST rate', 'items.*.quantity' => 'quantity', 'items.*.rate' => 'rate', 'items.*.unit' => 'unit']);

        $items = collect($request->input('items'))->values()->map(function ($row, $i) {
            $product = ! empty($row['product_id']) ? Product::find($row['product_id']) : null;

            return [
                'product_id' => $product?->id,
                'product_code' => $product?->code,
                'description' => trim($row['description']),
                'detail' => trim((string) ($row['detail'] ?? '')) ?: null,
                'hsn_code' => ($row['hsn_code'] ?? null) ?: $product?->hsn_code,
                'quantity' => round((float) $row['quantity'], 3),
                'unit' => $row['unit'],
                'rate' => round((float) $row['rate'], 3),
                'amount' => QuotationTotals::lineAmount($row['quantity'], $row['rate']),
                'sort' => $i,
            ];
        })->all();

        // A products bill lists at least one Product Master product; freight or mould charges can sit beside it as text.
        if ($request->input('bill_for') === 'products' && ! array_filter(array_column($items, 'product_id'))) {
            throw ValidationException::withMessages(['items' => 'This is a products bill: search and pick at least one product from Product Master.']);
        }

        $taxable = round(array_sum(array_column($items, 'amount')), 2);
        if ($taxable <= 0) {
            throw ValidationException::withMessages(['items' => 'The bill comes to ₹0. Enter a quantity and rate for at least one item.']);
        }

        $interstate = $request->boolean('is_interstate');
        $voucher->fill([
            'bill_for' => $request->input('bill_for'),
            'main_ledger_id' => $request->integer('main_ledger_id'),
            'counter_ledger_id' => $request->integer('counter_ledger_id'),
            'taxable_amount' => $taxable,
            'gst_rate' => $request->input('gst_rate'),
            'is_interstate' => $interstate,
        ]);
        $voucher->sales_order_id = $voucher->type === 'sales' ? ($request->integer('sales_order_id') ?: null) : null;

        $side = $voucher->type === 'sales' ? 'output' : 'input';
        $gst = collect(['cgst', 'sgst', 'igst'])->mapWithKeys(fn ($part) => [$part => Ledger::system("{$side}_{$part}")->id])->all();
        $build = $voucher->type === 'sales' ? 'sale' : 'purchase';

        $lines = VoucherLines::$build(
            $voucher->main_ledger_id, $voucher->counter_ledger_id, $taxable, $request->input('gst_rate'), $interstate, $gst
        );

        // A sale bill can be rounded to a whole rupee; the paise go to the Round Off account.
        $exact = VoucherLines::gst($taxable, $request->input('gst_rate'), $interstate)['total'];
        $voucher->round_off = $voucher->type === 'sales' && $request->boolean('round_off') ? round(round($exact) - $exact, 2) : 0;

        return VoucherLines::roundParty($lines, (float) $voucher->round_off, fn () => Ledger::roundOff()->id);
    }

    protected function journalLines(Request $request, Voucher $voucher): array
    {
        $request->validate([
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.ledger_id' => ['required', 'integer', 'exists:ledgers,id'],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
        ], [
            'lines.*.ledger_id.required' => 'Pick an account.',
        ]);

        $lines = collect($request->input('lines'))->values()->map(fn ($row) => [
            'ledger_id' => (int) $row['ledger_id'],
            'debit' => round((float) ($row['debit'] ?? 0), 2),
            'credit' => round((float) ($row['credit'] ?? 0), 2),
        ]);

        foreach ($lines as $i => $line) {
            if (($line['debit'] > 0) === ($line['credit'] > 0)) {
                throw ValidationException::withMessages(["lines.$i.debit" => 'Enter either a debit or a credit on this line.']);
            }
        }

        $this->assertActive($lines->pluck('ledger_id')->unique()->all(), $voucher, 'lines');

        if ($lines->pluck('ledger_id')->unique()->count() < 2) {
            throw ValidationException::withMessages(['lines' => 'An adjustment needs at least two different accounts.']);
        }
        if (! VoucherLines::isBalanced($lines->all())) {
            $debit = VoucherLines::total($lines->all(), 'debit');
            $credit = VoucherLines::total($lines->all(), 'credit');
            throw ValidationException::withMessages(['lines' => "Debits (₹{$debit}) and credits (₹{$credit}) must be equal."]);
        }

        $voucher->fill(['main_ledger_id' => null, 'counter_ledger_id' => null, 'taxable_amount' => null, 'gst_rate' => null, 'is_interstate' => false]);

        return $lines->all();
    }

    /** Both ledgers exist, differ, are active and belong to a group this voucher type can use. */
    protected function validateLedgers(Request $request, Voucher $voucher): void
    {
        $definition = Voucher::TYPES[$voucher->type];
        $inGroups = fn (string $field) => Rule::exists('ledgers', 'id')->whereIn('ledger_group', Voucher::allowedGroups($voucher->type, $field));

        $request->validate([
            'main_ledger_id' => ['required', 'integer', $inGroups('main')],
            'counter_ledger_id' => ['required', 'integer', 'different:main_ledger_id', $inGroups('counter')],
        ], [
            'main_ledger_id.exists' => "That ledger can't be used for \"{$definition['main']}\".",
            'counter_ledger_id.exists' => "That ledger can't be used for \"{$definition['counter']}\".",
            'counter_ledger_id.different' => 'The two accounts must be different.',
        ], [
            'main_ledger_id' => strtolower($definition['main']),
            'counter_ledger_id' => strtolower($definition['counter']),
        ]);

        $this->assertActive([$request->integer('main_ledger_id')], $voucher, 'main_ledger_id');
        $this->assertActive([$request->integer('counter_ledger_id')], $voucher, 'counter_ledger_id');
    }

    /** An inactive ledger can stay on a voucher that already uses it, but can't be newly posted to. */
    protected function assertActive(array $ids, Voucher $voucher, string $field): void
    {
        $used = $voucher->exists ? $voucher->lines()->pluck('ledger_id')->all() : [];
        $names = Ledger::whereIn('id', array_diff($ids, $used))->where('status', 'inactive')->pluck('name');

        if ($names->isNotEmpty()) {
            throw ValidationException::withMessages([$field => $names->join(', ').' is inactive.']);
        }
    }
}
