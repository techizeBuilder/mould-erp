<?php

namespace App\Http\Controllers\Documents;

use App\Http\Controllers\Accounts\VoucherController;
use App\Http\Controllers\Controller;
use App\Models\Ledger;
use App\Models\PurchaseRequest;
use App\Models\TradeDocument;
use App\Models\TradeDocumentItem;
use App\Models\Voucher;
use App\Support\DocumentPrint;
use App\Support\PrintFields;
use App\Support\QuotationTotals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Credit notes, debit notes, purchase orders and delivery challans. The route says which one ("type"). */
class TradeDocumentController extends Controller
{
    public function index(Request $request)
    {
        $type = $this->type($request);
        $term = '%'.$request->query('search', '').'%';

        return view('documents.index', [
            'type' => $type,
            'definition' => TradeDocument::TYPES[$type],
            'documents' => TradeDocument::with('partyLedger:id,name')->where('type', $type)
                ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q->where('number', 'like', $term)->orWhereHas('partyLedger', fn ($l) => $l->where('name', 'like', $term))))
                ->when($request->filled('from'), fn ($q) => $q->whereDate('doc_date', '>=', $request->from))
                ->when($request->filled('to'), fn ($q) => $q->whereDate('doc_date', '<=', $request->to))
                ->latest('doc_date')->latest('id')->paginate(25)->withQueryString(),
        ]);
    }

    public function create(Request $request)
    {
        $type = $this->type($request);
        $document = new TradeDocument(['number' => TradeDocument::nextNumber($type), 'title' => TradeDocument::TYPES[$type]['title'], 'doc_date' => today(), 'details' => []]);
        $document->type = $type;
        $rows = [];

        if ($document->isNote() && $request->filled('bill')) {
            $rows = $this->fromBill($document, Voucher::where('type', 'sales')->with('items')->findOrFail($request->integer('bill')));
        } elseif ($type === 'purchase_order' && $request->filled('request')) {
            $rows = $this->fromPurchaseRequest($document, PurchaseRequest::with(['item', 'supplier'])->where('status', 'ordered')->findOrFail($request->integer('request')));
        }

        return $this->form($request, $document, $rows);
    }

    public function store(Request $request)
    {
        $document = new TradeDocument;
        $document->type = $this->type($request);
        $document->created_by = $request->user()->id;
        $this->save($request, $document);

        return redirect($document->routeTo('print'))->with('success', "{$document->label()} {$document->number} saved.");
    }

    public function edit(Request $request, TradeDocument $document)
    {
        $this->check($request, $document);

        return $this->form($request, $document, $document->items->map->toFormRow()->all());
    }

    public function update(Request $request, TradeDocument $document)
    {
        $this->check($request, $document);
        $this->save($request, $document);

        return redirect($document->routeTo('print'))->with('success', "{$document->label()} {$document->number} updated.");
    }

    public function print(Request $request, TradeDocument $document)
    {
        $this->check($request, $document);

        return view('print.document', [
            'd' => DocumentPrint::document($document),
            'back' => route('documents.'.$document->definition()['uri'].'.index'),
            'edit' => $request->user()->canModule($document->module(), 'edit') ? $document->routeTo('edit') : null,
        ]);
    }

    /** Also run by the list pages' bulk delete, so the document's own type decides whose rights apply. */
    public function destroy(TradeDocument $document)
    {
        abort_unless(auth()->user()->canModule($document->module(), 'delete'), 403, "You can't delete {$document->label()} {$document->number}.");
        $document->remove();

        return redirect()->route('documents.'.$document->definition()['uri'].'.index')->with('success', "{$document->label()} {$document->number} deleted.");
    }

    /** Product Master search for a line, for anyone who can make or change one of these documents. */
    public function productSearch(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(collect(TradeDocument::TYPES)->contains(fn ($t) => $user->canModule($t['module'], 'create') || $user->canModule($t['module'], 'edit')), 403);

        return app(VoucherController::class)->productSearch($request);
    }

    protected function type(Request $request): string
    {
        return $request->route()->defaults['type'];
    }

    protected function check(Request $request, TradeDocument $document): void
    {
        abort_unless($document->type === $this->type($request), 404);
    }

    /** A note for a sale bill starts as the whole bill; lines not returned are then removed. */
    protected function fromBill(TradeDocument $document, Voucher $bill): array
    {
        $document->party_ledger_id = $bill->main_ledger_id;
        $document->is_interstate = $bill->is_interstate;
        $document->details = ['original_invoice' => ($bill->reference ?: $bill->code).' dt. '.DocumentPrint::date($bill->voucher_date)];

        return $bill->items->map(fn ($i) => ['gst_rate' => (float) $bill->gst_rate, 'amount' => (float) $i->amount] + $i->toFormRow())->all();
    }

    /** Everything on order from the same supplier, starting with the request picked. */
    protected function fromPurchaseRequest(TradeDocument $document, PurchaseRequest $request): array
    {
        $document->party_ledger_id = $request->supplier_ledger_id;
        $document->is_interstate = DocumentPrint::interstate($request->supplier?->gstin, $request->supplier?->state);

        return [[
            'description' => $request->item->name,
            'due_on' => $request->expected_on?->format('Y-m-d'),
            'quantity' => $request->outstanding(),
            'unit' => array_key_exists($request->item->unit, TradeDocumentItem::UNITS) ? $request->item->unit : 'nos',
            'rate' => $request->rate === null ? null : (float) $request->rate,
            'gst_rate' => 18,
        ]];
    }

    protected function form(Request $request, TradeDocument $document, array $rows)
    {
        $definition = $document->definition();

        return view('documents.form', [
            'document' => $document,
            'definition' => $definition,
            'parties' => Ledger::whereIn('ledger_group', $definition['groups'])
                ->where(fn ($q) => $q->where('status', 'active')->orWhere('id', $document->party_ledger_id))
                ->orderBy('name')->get(['id', 'name', 'ledger_group', 'gstin', 'state'])
                ->map(fn (Ledger $l) => ['id' => $l->id, 'name' => $l->name, 'interstate' => DocumentPrint::interstate($l->gstin, $l->state)]),
            'rows' => $request->old('items', $rows ?: [[]]),
            'sections' => PrintFields::sections($document->type),
            'details' => $document->details ?? [],
        ]);
    }

    protected function save(Request $request, TradeDocument $document): void
    {
        $definition = $document->definition();
        $request->merge(['number' => trim((string) $request->input('number'))]);
        $data = $request->validate([
            'number' => ['required', 'string', 'max:40', Rule::unique('trade_documents')->where('type', $document->type)->ignore($document->id)],
            'title' => ['required', 'string', 'max:60'],
            'doc_date' => ['required', 'date'],
            'party_ledger_id' => ['required', 'integer', Rule::exists('ledgers', 'id')->whereIn('ledger_group', $definition['groups'])],
            'is_interstate' => ['required', 'boolean'],
            'round_off' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['nullable', 'integer', 'exists:products,id'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.detail' => ['nullable', 'string', 'max:500'],
            'items.*.hsn_code' => ['nullable', 'string', 'max:20'],
            'items.*.due_on' => ['nullable', 'date'],
            'items.*.quantity' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
            'items.*.unit' => ['required', Rule::in(array_keys(TradeDocumentItem::UNITS))],
            'items.*.rate' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'items.*.amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'items.*.gst_rate' => ['required', 'numeric', Rule::in(Voucher::GST_RATES)],
        ], [
            'number.unique' => "{$definition['label']} number :input is already used.",
            'items.required' => 'Add at least one item.',
            'items.*.description.required' => 'Pick a product or describe the item.',
        ], [
            'doc_date' => 'date', 'party_ledger_id' => strtolower($definition['party']), 'items.*.quantity' => 'quantity', 'items.*.rate' => 'rate',
            'items.*.amount' => 'amount', 'items.*.unit' => 'unit', 'items.*.gst_rate' => 'GST rate', 'items.*.due_on' => 'due date',
        ]);
        $details = PrintFields::validated($request, $document->type);

        $items = collect($data['items'])->values()->map(function ($row, $i) {
            $quantity = isset($row['quantity']) ? round((float) $row['quantity'], 3) : null;
            $rate = isset($row['rate']) ? round((float) $row['rate'], 3) : null;

            return [
                'product_id' => $row['product_id'] ?? null,
                'description' => trim($row['description']),
                'detail' => trim((string) ($row['detail'] ?? '')) ?: null,
                'hsn_code' => $row['hsn_code'] ?? null,
                'due_on' => $row['due_on'] ?? null,
                'quantity' => $quantity,
                'unit' => $row['unit'],
                'rate' => $rate,
                // With a quantity and rate the amount follows from them; otherwise it is what was entered.
                'amount' => $quantity !== null && $rate !== null ? QuotationTotals::lineAmount($quantity, $rate) : round((float) ($row['amount'] ?? 0), 2),
                'gst_rate' => (float) $row['gst_rate'],
                'sort' => $i,
            ];
        })->all();

        // A challan may go out without a value; everything else is about money.
        if ($document->type !== 'delivery_note' && array_sum(array_column($items, 'amount')) <= 0) {
            throw ValidationException::withMessages(['items' => 'The total is ₹0. Enter a quantity and rate, or an amount, for at least one item.']);
        }

        $ledger = Ledger::with('customer')->findOrFail($data['party_ledger_id']);
        $document->fill(collect($data)->only(['number', 'title', 'doc_date', 'party_ledger_id', 'is_interstate'])->all());
        $document->party = DocumentPrint::ledgerParty($ledger);
        $document->details = $details;
        $document->store($items, $request->boolean('round_off'));
    }
}
