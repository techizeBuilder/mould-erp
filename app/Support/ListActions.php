<?php

namespace App\Support;

use App\Http\Controllers as C;
use App\Models as M;
use DomainException;
use Illuminate\Database\Eloquent\Model;

/**
 * What each list page allows from its rows and its bulk bar.
 *
 * model   the records
 * module  whose edit / delete rights apply (null = Super Admin only)
 * delete  [controller, route parameter]: its destroy() runs for every record, so its rules still hold
 * options the statuses a record may be given from the list
 * apply   gives one record a status; returns the reason when it can't
 */
class ListActions
{
    public static function get(string $list): array
    {
        $definition = match ($list) {
            'necks' => self::simple(M\Neck::class, 'neck_master', [C\Masters\NeckController::class, 'neck']),
            'moulds' => self::simple(M\Mould::class, 'mould_master', [C\Masters\MouldController::class, 'mould']),
            'products' => self::simple(M\Product::class, 'product_master', [C\Masters\ProductController::class, 'product']),
            'machines' => self::simple(M\Machine::class, 'machine_master', [C\Masters\MachineController::class, 'machine']),
            'customers' => self::simple(M\Customer::class, 'orders_customers', [C\Orders\CustomerController::class, 'customer']),
            'retention' => self::simple(M\Customer::class, 'sales_retention', [C\Sales\RetentionController::class, 'customer']),
            'items' => self::simple(M\StockItem::class, 'inventory', [C\Inventory\StockItemController::class, 'item']),
            'ledgers' => self::ledgers(),
            'users' => self::users(),
            'employees' => self::employees(),
            'shifts' => self::shifts(),
            'leads' => self::leads(),
            'quotations' => self::quotations(),
            'followups' => self::followUps(),
            'purchase-requests' => self::purchaseRequests(),
            'bill-uploads' => self::billUploads(),
            'sales-orders' => ['model' => M\SalesOrder::class, 'module' => 'orders_sales', 'delete' => [C\Orders\SalesOrderController::class, 'salesOrder']],
            'vouchers' => ['model' => M\Voucher::class, 'module' => 'accounts_vouchers', 'delete' => [C\Accounts\VoucherController::class, 'voucher']],
            'payroll' => ['model' => M\PayrollRun::class, 'module' => 'hr_payroll', 'delete' => [C\Hr\PayrollController::class, 'run']],
            'credit-notes' => self::tradeDocuments('credit_notes'),
            'debit-notes' => self::tradeDocuments('debit_notes'),
            'purchase-orders' => self::tradeDocuments('purchase_orders'),
            'delivery-challans' => self::tradeDocuments('delivery_challans'),
            default => abort(404),
        };

        return $definition + ['delete' => null, 'options' => null, 'apply' => null, 'needs' => [], 'current' => fn (Model $r) => $r->status];
    }

    public static function allows(array $definition, string $action): bool
    {
        $user = auth()->user();

        return $definition['module'] === null ? (bool) $user?->isSuperAdmin() : (bool) $user?->canModule($definition['module'], $action);
    }

    /** A plain status column that can be set to any of the model's statuses. */
    private static function simple(string $model, string $module, array $delete): array
    {
        return [
            'model' => $model,
            'module' => $module,
            'delete' => $delete,
            'options' => fn (?Model $r) => $model::STATUSES,
            'apply' => function (Model $r, string $status) {
                $r->forceFill(['status' => $status])->save();

                return null;
            },
        ];
    }

    /** destroy() checks the rights on each document's own type, as the four lists share one table. */
    private static function tradeDocuments(string $module): array
    {
        return ['model' => M\TradeDocument::class, 'module' => $module, 'delete' => [C\Documents\TradeDocumentController::class, 'document']];
    }

    private static function ledgers(): array
    {
        $base = self::simple(M\Ledger::class, 'accounts_ledgers', [C\Accounts\LedgerController::class, 'ledger']);

        return [
            'options' => fn (?Model $r) => $r?->isSystem() ? [] : M\Ledger::STATUSES,
            'apply' => function (Model $r, string $status) use ($base) {
                return $r->isSystem() ? "{$r->name} is a built-in account and stays active." : $base['apply']($r, $status);
            },
        ] + $base;
    }

    private static function users(): array
    {
        $statuses = ['active' => 'Active', 'inactive' => 'Inactive'];

        return [
            'model' => M\User::class,
            'module' => null,
            'delete' => [C\Admin\SubAdminController::class, 'user'],
            'current' => fn (Model $r) => $r->is_active ? 'active' : 'inactive',
            'options' => fn (?Model $r) => $statuses,
            'apply' => function (Model $r, string $status) {
                if ($r->isSuperAdmin()) {
                    return 'The Super Admin account cannot be changed here.';
                }
                $r->update(['is_active' => $status === 'active']);

                return null;
            },
        ];
    }

    private static function shifts(): array
    {
        return [
            'model' => M\Shift::class,
            'module' => 'hr_shifts',
            'delete' => [C\Hr\ShiftController::class, 'shift'],
            'current' => fn (Model $r) => $r->is_active ? 'active' : 'inactive',
            'options' => fn (?Model $r) => ['active' => 'Active', 'inactive' => 'Inactive'],
            'apply' => function (Model $r, string $status) {
                $r->update(['is_active' => $status === 'active']);

                return null;
            },
        ];
    }

    private static function employees(): array
    {
        return [
            'apply' => function (Model $r, string $status) {
                // Someone marked Left needs a last working day: today, unless one is already recorded.
                $r->forceFill([
                    'status' => $status,
                    'leaving_date' => $status === 'left' ? ($r->leaving_date ?? today()->max($r->joining_date ?? today())) : null,
                ])->save();

                return null;
            },
        ] + self::simple(M\Employee::class, 'hr_employees', [C\Hr\EmployeeController::class, 'employee']);
    }

    private static function leads(): array
    {
        // Qualified, Quoted and Won come from qualification and quotations, so they aren't picked by hand.
        $manual = array_intersect_key(M\Lead::STATUSES, array_flip(M\Lead::MANUAL_STATUSES));

        return [
            'model' => M\Lead::class,
            'module' => 'sales_leads',
            'delete' => [C\Sales\LeadController::class, 'lead'],
            'options' => fn (?Model $r) => $manual,
            'needs' => ['lost' => ['lost_reason', M\Lead::LOST_REASONS]],
            'apply' => function (Model $r, string $status, ?string $reason) {
                $r->forceFill(['status' => $status, 'lost_reason' => $status === 'lost' ? $reason : null])->save();

                return null;
            },
        ];
    }

    private static function quotations(): array
    {
        // Won asks for the order date, PO and payment, so it is done on the quotation itself.
        $fromList = array_diff_key(M\Quotation::STATUSES, ['draft' => 1, 'won' => 1, 'revised' => 1]);

        return [
            'model' => M\Quotation::class,
            'module' => 'sales_quotations',
            'delete' => [C\Sales\QuotationController::class, 'quotation'],
            'options' => fn (?Model $r) => $r ? array_intersect_key($fromList, array_flip($r->nextStatuses())) : $fromList,
            'needs' => ['lost' => ['lost_reason', M\Lead::LOST_REASONS]],
            'apply' => function (Model $r, string $status, ?string $reason) {
                try {
                    $r->changeStatus($status, ['lost_reason' => $reason], auth()->user());
                } catch (DomainException $e) {
                    return $r->number().': '.$e->getMessage();
                }

                return null;
            },
        ];
    }

    private static function followUps(): array
    {
        return [
            'model' => M\FollowUp::class,
            'module' => 'sales_followups',
            'delete' => [C\Sales\FollowUpController::class, 'followUp'],
            // Done needs the outcome of the call, so only cancelling is offered here.
            'options' => fn (?Model $r) => $r && ! $r->isPending() ? [] : ['cancelled' => 'Cancelled'],
            'apply' => function (Model $r) {
                if (! $r->isPending()) {
                    return 'A follow-up that is already closed was left as it is.';
                }
                $r->forceFill(['status' => 'cancelled'])->save();

                return null;
            },
        ];
    }

    private static function purchaseRequests(): array
    {
        return [
            'model' => M\PurchaseRequest::class,
            'module' => 'purchase',
            // Ordering and receiving need a supplier and quantities, so only cancelling is offered here.
            'options' => fn (?Model $r) => $r && ! in_array($r->status, ['open', 'ordered'], true) ? [] : ['cancelled' => 'Cancelled'],
            'apply' => function (Model $r) {
                if (! in_array($r->status, ['open', 'ordered'], true)) {
                    return "{$r->code} is already closed.";
                }
                $r->forceFill(['status' => 'cancelled'])->save();

                return null;
            },
        ];
    }

    private static function billUploads(): array
    {
        $statuses = ['new' => 'New', 'checked' => 'Checked', 'rejected' => 'Rejected'];

        return [
            'model' => M\BillUpload::class,
            'module' => 'accounts_vouchers',
            'options' => fn (?Model $r) => $r?->status === 'entered' ? [] : $statuses,
            'apply' => function (Model $r, string $status) {
                if ($r->status === 'entered') {
                    return "Bill photo #{$r->id} is already entered in the books.";
                }
                $r->forceFill(['status' => $status, 'reviewed_by' => auth()->id(), 'reviewed_at' => now()])->save();

                return null;
            },
        ];
    }
}
