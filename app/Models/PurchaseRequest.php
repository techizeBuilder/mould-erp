<?php

namespace App\Models;

use App\Models\Concerns\HasMasterCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something to buy: open → ordered (with a supplier) → received into stock, or cancelled. */
class PurchaseRequest extends Model
{
    use HasMasterCode;

    public const CODE_PREFIX = 'PR';

    public const STATUSES = [
        'open' => 'To order',
        'ordered' => 'Ordered',
        'received' => 'Received',
        'cancelled' => 'Cancelled',
    ];

    public const REASONS = [
        'low_stock' => 'Low stock',
        'sales_order' => 'Sales order needs it',
        'manual' => 'Requested',
    ];

    protected $fillable = ['stock_item_id', 'quantity', 'reason', 'sales_order_id', 'supplier_ledger_id', 'rate', 'expected_on', 'note'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'received_qty' => 'decimal:3',
            'rate' => 'decimal:3',
            'expected_on' => 'date',
            'ordered_at' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id');
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Ledger::class, 'supplier_ledger_id');
    }

    /** Still coming in: not yet received in full, not cancelled. */
    public function scopePending(Builder $query): void
    {
        $query->whereIn('status', ['open', 'ordered']);
    }

    /** What is still to arrive. */
    public function outstanding(): float
    {
        return max(0, round((float) $this->quantity - (float) $this->received_qty, 3));
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? $this->reason;
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            'open' => 'bg-amber-50 text-amber-700',
            'ordered' => 'bg-sky-50 text-sky-700',
            'received' => 'bg-emerald-50 text-emerald-700',
            default => 'bg-slate-100 text-slate-600',
        };
    }
}
