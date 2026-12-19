<?php

namespace App\Http\Controllers\Documents;

use App\Http\Controllers\Controller;
use App\Models\SalesOrder;
use App\Models\Voucher;
use App\Support\DocumentPrint;
use App\Support\PrintFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** A sale bill as a tax invoice, and a sales order, in the company's printed format, with their extra printed details. */
class PrintController extends Controller
{
    public function invoice(Request $request, Voucher $voucher)
    {
        $this->allowInvoice($request, $voucher, 'view');

        return view('print.document', [
            'd' => DocumentPrint::invoice($voucher),
            'back' => $this->invoicePage($request, $voucher),
            'edit' => $this->canEditInvoice($request, $voucher) ? route('print.invoice.details', $voucher) : null,
        ]);
    }

    public function invoiceDetails(Request $request, Voucher $voucher)
    {
        $this->allowInvoice($request, $voucher, 'edit');

        return $this->detailsForm($voucher, 'invoice', 'Tax Invoice '.($voucher->reference ?: $voucher->code),
            ($voucher->print_details ?? []) + DocumentPrint::invoiceDefaults($voucher->load(['dispatch', 'salesOrder'])),
            route('print.invoice.details.save', $voucher), route('print.invoice', $voucher));
    }

    public function saveInvoiceDetails(Request $request, Voucher $voucher)
    {
        $this->allowInvoice($request, $voucher, 'edit');
        $this->saveDetails($request, $voucher, 'invoice');

        return redirect()->route('print.invoice', $voucher)->with('success', 'Invoice details saved.');
    }

    public function salesOrder(Request $request, SalesOrder $salesOrder)
    {
        abort_unless($this->can($request, 'orders_sales', 'view'), 403);

        return view('print.document', [
            'd' => DocumentPrint::salesOrder($salesOrder),
            'back' => route('orders.sales.show', $salesOrder),
            'edit' => $this->can($request, 'orders_sales', 'edit') ? route('print.sales-order.details', $salesOrder) : null,
        ]);
    }

    public function salesOrderDetails(Request $request, SalesOrder $salesOrder)
    {
        abort_unless($this->can($request, 'orders_sales', 'edit'), 403);

        return $this->detailsForm($salesOrder, 'sales_order', "Sales Order {$salesOrder->code}", ($salesOrder->print_details ?? []) + DocumentPrint::salesOrderDefaults($salesOrder),
            route('print.sales-order.details.save', $salesOrder), route('print.sales-order', $salesOrder));
    }

    public function saveSalesOrderDetails(Request $request, SalesOrder $salesOrder)
    {
        abort_unless($this->can($request, 'orders_sales', 'edit'), 403);
        $this->saveDetails($request, $salesOrder, 'sales_order');

        return redirect()->route('print.sales-order', $salesOrder)->with('success', 'Order details saved.');
    }

    protected function detailsForm(Model $record, string $kind, string $heading, array $details, string $action, string $back)
    {
        return view('documents.details', [
            'heading' => $heading, 'details' => $details, 'sections' => PrintFields::sections($kind),
            'items' => $record->items, 'action' => $action, 'back' => $back,
        ]);
    }

    /** Only what is printed beside the figures: quantities, rates and totals are never touched here. */
    protected function saveDetails(Request $request, Model $record, string $kind): void
    {
        $details = PrintFields::validated($request, $kind);
        $notes = $request->validate(['notes' => ['nullable', 'array'], 'notes.*' => ['nullable', 'string', 'max:500']])['notes'] ?? [];

        DB::transaction(function () use ($record, $details, $notes) {
            $record->forceFill(['print_details' => $details ?: null])->save();
            foreach ($record->items as $item) {
                if (array_key_exists($item->id, $notes)) {
                    $item->forceFill(['detail' => $notes[$item->id] ?: null])->save();
                }
            }
        });
    }

    protected function can(Request $request, string $module, string $action): bool
    {
        return $request->user()->canModule($module, $action);
    }

    /** Accounts can print any sale bill; the POS counter only its own. */
    protected function allowInvoice(Request $request, Voucher $voucher, string $action): void
    {
        abort_unless($voucher->type === 'sales', 404);
        abort_unless($action === 'edit' ? $this->canEditInvoice($request, $voucher)
            : $this->can($request, 'accounts_vouchers', 'view') || ($voucher->isPos() && $this->can($request, 'pos', 'view')), 403);
    }

    protected function canEditInvoice(Request $request, Voucher $voucher): bool
    {
        return $this->can($request, 'accounts_vouchers', 'edit') || ($voucher->isPos() && $this->can($request, 'pos', 'create'));
    }

    protected function invoicePage(Request $request, Voucher $voucher): string
    {
        return $voucher->isPos() && $this->can($request, 'pos', 'view') ? route('pos.show', $voucher) : route('accounts.vouchers.show', $voucher);
    }
}
