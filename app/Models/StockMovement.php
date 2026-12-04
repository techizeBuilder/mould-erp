<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One change in stock. Quantity is signed: + in, − out. */
class StockMovement extends Model
{
    /** label, direction (+1 in, −1 out, 0 either way). */
    public const TYPES = [
        'opening' => ['Opening stock', 1],
        'purchase_in' => ['Received from supplier', 1],
        'production_in' => ['Produced (finished goods in)', 1],
        'issue' => ['Issued to production', -1],
        'return_in' => ['Returned from production', 1],
        'dispatch' => ['Dispatched to customer', -1],
        'qc_reusable' => ['Semi-rejected (reusable) from QC', 1],
        'packing_used' => ['Used for packing', -1],
        'packing_return' => ['Returned from packing', 1],
        'unpacked' => ['Packing undone', -1],
        'sale_return' => ['Back in stock (bill cancelled)', 1],
        'adjust' => ['Stock count / adjustment', 0],
    ];

    protected $fillable = ['moved_on', 'type', 'quantity', 'balance_after', 'sales_order_id', 'purchase_request_id', 'reference', 'note'];

    protected function casts(): array
    {
        return ['moved_on' => 'date', 'quantity' => 'decimal:3', 'balance_after' => 'decimal:3'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id');
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function purchaseRequest(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequest::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type][0] ?? $this->type;
    }
}
