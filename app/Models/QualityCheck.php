<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** QC result of one production entry. product_type keeps each type of product's figures separate. */
class QualityCheck extends Model
{
    protected $fillable = ['production_entry_id', 'product_id', 'product_type', 'checked_on', 'approved_qty', 'rejected_qty', 'semi_rejected_qty', 'reject_reason'];

    protected function casts(): array
    {
        return ['checked_on' => 'date', 'approved_qty' => 'integer', 'rejected_qty' => 'integer', 'semi_rejected_qty' => 'integer', 'packed_qty' => 'integer'];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(ProductionEntry::class, 'production_entry_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Approved pieces not packed yet. */
    public function toPack(): int
    {
        return max(0, $this->approved_qty - $this->packed_qty);
    }

    /** Checks with approved pieces still waiting for packing. */
    public function scopeWaitingForPacking(Builder $query): void
    {
        $query->whereColumn('packed_qty', '<', 'approved_qty');
    }

    public function packingLots(): HasMany
    {
        return $this->hasMany(PackingLot::class);
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }
}
