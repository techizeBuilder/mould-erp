<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Sales\Concerns\HandlesCustomerDetails;
use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\Ledger;
use App\Models\Product;
use App\Models\StockItem;
use App\Models\Voucher;
use App\Models\VoucherItem;
use App\Support\BillsDue;
use App\Support\Pos;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * POS: direct bills at the counter. A bill goes to Accounts as a Sale Bill and takes its products out of finished stock;
 * "Paid" also records the money received.
 */
class PosController extends Controller
{
    public function index()
    {
        // This is the menu link: someone who may see POS but not bill gets the bills, not "Access denied".
        if (! auth()->user()->canModule('pos', 'create')) {
            return redirect()->route('pos.bills');
        }

        $products = Product::where('status', 'active')->orderBy('name')
            ->get(['id', 'code', 'name', 'product_type', 'unit', 'pieces_per_pack', 'hsn_code', 'image_path']);
        $stock = StockItem::whereIn('product_id', $products->pluck('id'))->pluck('quantity', 'product_id');

        $ready = Pos::readyOrders();

        return view('pos.index', [
            'products' => $products->map(fn (Product $p) => [
                'id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'type' => $p->product_type, 'unit' => 'pcs', 'ppp' => $p->pieces_per_pack,
                'hsn' => $p->hsn_code, 'img' => $p->imageUrl(), 'stock' => (float) ($stock[$p->id] ?? 0),
            ])->values(),
            'ready' => $ready->map(fn ($r) => [
                'id' => $r['order']->id, 'code' => $r['order']->code, 'remaining' => $r['remaining'], 'billed' => $r['billed'],
                'customer' => $this->customerJson($r['order']->customer),
                'lines' => BillsDue::linesForOrder($r['order']), 'gst' => (float) $r['order']->gst_percent,
            ])->values(),
            'moneyLedgers' => Ledger::whereIn('ledger_group', Ledger::CASH_GROUPS)->where('status', 'active')->orderByRaw("CASE WHEN system_key = 'cash' THEN 0 ELSE 1 END")->orderBy('name')->get(['id', 'name', 'ledger_group']),
            'companyState' => (string) config('company.state'),
            'companyGstin' => (string) config('company.gstin'),
            'units' => VoucherItem::UNITS,
            'dispatchModes' => Dispatch::MODES,
            'vehicleModes' => Dispatch::VEHICLE_MODES,
            'ewayLimit' => Dispatch::EWAY_LIMIT,
        ]);
    }

    /** Customers for the bill's search box. */
    public function customers(Request $request): JsonResponse
    {
        $term = '%'.trim((string) $request->query('q')).'%';

        return response()->json(Customer::where('status', 'active')
            ->where(fn ($q) => $q->where('company_name', 'like', $term)->orWhere('code', 'like', $term)->orWhere('phone', 'like', $term)
                ->orWhere('contact_person', 'like', $term)->orWhere('gstin', 'like', $term))
            ->orderBy('company_name')->limit(15)->get()
            ->map(fn (Customer $c) => $this->customerJson($c))->values());
    }

    /** A picked customer's last rates for each product (from their order history). */
    public function rates(Customer $customer): JsonResponse
    {
        return response()->json([
            'rates' => $customer->lastRates(Product::where('status', 'active')->pluck('id')->all()),
            'balance' => round($customer->ledgerBalance(), 2),
        ]);
    }

    public function store(Request $request)
    {
        $new = ! $request->filled('customer_id');
        $data = $request->validate([
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')],
            'sales_order_id' => ['nullable', 'integer'],
            'voucher_date' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:60'],
            'narration' => ['nullable', 'string', 'max:300'],
            'gst_rate' => ['required', 'numeric', Rule::in(Voucher::GST_RATES)],
            'is_interstate' => ['required', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['nullable', 'integer', 'exists:products,id'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.hsn_code' => ['nullable', 'string', 'max:20'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'items.*.unit' => ['required', Rule::in(array_keys(VoucherItem::UNITS))],
            'items.*.rate' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'payment' => ['required', Rule::in(['paid', 'pending'])],
            'payment_mode' => ['nullable', Rule::in(array_keys(Voucher::PAYMENT_MODES))],
            'money_ledger_id' => ['nullable', 'integer'],
        ] + ($new ? [
            'customer.company_name' => ['required', 'string', 'max:255'],
            'customer.phone' => ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s()]{7,20}$/'],
            'customer.contact_person' => ['nullable', 'string', 'max:100'],
            'customer.gstin' => ['nullable', 'regex:/^[0-9]{2}[A-Za-z]{5}[0-9]{4}[A-Za-z][0-9A-Za-z][Zz][0-9A-Za-z]$/'],
            'customer.state' => ['nullable', 'string', 'max:100'],
            'customer.city' => ['nullable', 'string', 'max:100'],
            'customer.address' => ['nullable', 'string', 'max:1000'],
        ] : []) + ['dispatch.enabled' => ['nullable', 'boolean']] + Dispatch::rules('dispatch.', $request->boolean('dispatch.enabled')), [
            'items.required' => 'Add at least one product to the bill.',
            'customer.company_name.required' => 'Pick a customer, or enter the new customer\'s name.',
            'customer.phone.required' => 'Enter the new customer\'s mobile number.',
            'customer.phone.regex' => 'Enter a valid mobile number.',
            'customer.gstin.regex' => 'GSTIN must look like 27ABCDE1234F1Z5.',
        ] + Dispatch::messages('dispatch.'), ['items.*.quantity' => 'quantity', 'items.*.rate' => 'rate', 'gst_rate' => 'GST rate']);

        try {
            $bill = Pos::bill($data, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $pass = $bill->dispatch()->value('code');

        return redirect()->route('pos.show', $bill)->with('success', "Bill {$bill->code} saved in Accounts".($bill->pos_payment === 'paid' ? ' and marked paid' : ' — payment pending').'. Stock updated.'
            .($pass ? " Gate pass {$pass} is ready to print." : ''));
    }

    /** The printable bill. */
    public function show(Voucher $voucher)
    {
        abort_unless($voucher->isPos() && $voucher->type === 'sales', 404);
        $voucher->load(['items.product', 'dispatch.exitedBy:id,name', 'mainLedger.customer', 'salesOrder:id,code,po_number', 'posReceipt.mainLedger', 'creator:id,name']);

        return view('pos.show', [
            'bill' => $voucher,
            'gst' => \App\Support\VoucherLines::gst($voucher->taxable_amount, $voucher->gst_rate, $voucher->is_interstate),
            'due' => Pos::dues()->get($voucher->id, 0.0),
        ]);
    }

    /** Adds dispatch details and a gate pass to a bill made without one, or changes them before the goods leave. */
    public function saveDispatch(Request $request, Voucher $voucher)
    {
        abort_unless($voucher->isPos() && $voucher->type === 'sales', 404);
        $data = $request->validate(Dispatch::rules('dispatch.'), Dispatch::messages('dispatch.'));

        try {
            $pass = Pos::saveDispatch($voucher, $data['dispatch'], $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('pos.show', $voucher)->with('success', "Gate pass {$pass->code} saved. Print it and hand it to the driver.");
    }

    /** POS bills, with whether each is paid. */
    public function bills(Request $request)
    {
        $from = $this->date($request->query('from'), today()->subDays(29));
        $to = $this->date($request->query('to'), today());
        $bills = Voucher::with(['mainLedger:id,name', 'salesOrder:id,code', 'creator:id,name', 'dispatch:id,voucher_id,code,status'])
            ->where('type', 'sales')->where('source', 'pos')
            ->whereBetween('voucher_date', [$from->toDateString(), $to->toDateString()])
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($q) => $q->where('code', 'like', '%'.$request->q.'%')
                ->orWhereHas('mainLedger', fn ($l) => $l->where('name', 'like', '%'.$request->q.'%'))))
            ->latest('voucher_date')->latest('id')->paginate(30)->withQueryString();

        return view('pos.bills', ['bills' => $bills, 'dues' => Pos::dues(), 'from' => $from, 'to' => $to]);
    }

    public function destroy(Request $request, Voucher $voucher)
    {
        try {
            Pos::cancel($voucher, $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('pos.bills')->with('success', "Bill {$voucher->code} cancelled: its products are back in stock and it is removed from Accounts.");
    }

    protected function customerJson(?Customer $c): ?array
    {
        return $c ? ['id' => $c->id, 'code' => $c->code, 'name' => $c->company_name, 'phone' => $c->phone, 'state' => $c->state, 'gstin' => $c->gstin, 'city' => $c->city,
            'ship_to' => collect([$c->deliveryAddress(), $c->city, $c->state])->filter()->unique()->join(', ')] : null;
    }

    protected function date(?string $value, Carbon $default): Carbon
    {
        try {
            return $value ? Carbon::parse($value)->startOfDay() : $default;
        } catch (\Throwable) {
            return $default;
        }
    }
}
