<?php

namespace App\Models;

use App\Models\Concerns\HasMasterCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One product of an approved sales order waiting to be (or being) made: queued → in production → completed. */
class ProductionJob extends Model
{
    use HasMasterCode;

    public const CODE_PREFIX = 'PJ';

    public const STATUSES = [
        'queued' => 'In queue',
        'in_production' => 'Under production',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = ['sales_order_id', 'sales_order_item_id', 'product_id', 'product_type', 'quantity', 'note'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'running' => 'boolean', 'completed_at' => 'datetime'];
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(ProductionEntry::class);
    }

    /** Not finished yet: in the queue or being made. */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', ['queued', 'in_production']);
    }

    /** Adds produced / approved / rejected / awaiting-QC piece counts. */
    public function scopeWithProgress(Builder $query): void
    {
        $query->withSum('entries as produced_qty', 'quantity')
            ->addSelect([
                'approved_qty' => QualityCheck::selectRaw('coalesce(sum(approved_qty), 0)')->whereIn('production_entry_id', ProductionEntry::select('id')->whereColumn('production_job_id', 'production_jobs.id')),
                'rejected_qty' => QualityCheck::selectRaw('coalesce(sum(rejected_qty), 0)')->whereIn('production_entry_id', ProductionEntry::select('id')->whereColumn('production_job_id', 'production_jobs.id')),
                'semi_qty' => QualityCheck::selectRaw('coalesce(sum(semi_rejected_qty), 0)')->whereIn('production_entry_id', ProductionEntry::select('id')->whereColumn('production_job_id', 'production_jobs.id')),
            ]);
    }

    /** Approved pieces still to make. */
    public function remaining(): int
    {
        return max(0, $this->quantity - (int) ($this->approved_qty ?? 0));
    }

    public function percent(): int
    {
        return $this->quantity ? (int) min(100, floor((int) ($this->approved_qty ?? 0) * 100 / $this->quantity)) : 0;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['queued', 'in_production'], true);
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            'queued' => 'bg-slate-100 text-slate-700',
            'in_production' => 'bg-sky-50 text-sky-700',
            'completed' => 'bg-emerald-50 text-emerald-700',
            default => 'bg-red-50 text-red-700',
        };
    }

    public function typeLabel(): string
    {
        return Product::TYPES[$this->product_type] ?? ucfirst($this->product_type);
    }
}
