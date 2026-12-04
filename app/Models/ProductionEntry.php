<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** What one machine made in one shift on one date, with the raw material and electricity it used. */
class ProductionEntry extends Model
{
    protected $fillable = ['produced_on', 'shift_id', 'machine_id', 'production_job_id', 'product_id', 'product_type', 'quantity', 'hours', 'paused_hours', 'maintenance_hours', 'raw_stock_item_id', 'raw_kg', 'electricity_kwh', 'remarks'];

    protected function casts(): array
    {
        return ['produced_on' => 'date', 'quantity' => 'integer', 'hours' => 'decimal:2', 'paused_hours' => 'decimal:2', 'maintenance_hours' => 'decimal:2', 'raw_kg' => 'decimal:3', 'electricity_kwh' => 'decimal:2'];
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(ProductionJob::class, 'production_job_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function rawItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class, 'raw_stock_item_id');
    }

    /** The raw materials used, each with its quantity. */
    public function materials(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ProductionEntryMaterial::class);
    }

    public function qualityCheck(): HasOne
    {
        return $this->hasOne(QualityCheck::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Pieces per running hour. */
    public function rate(): ?float
    {
        return (float) $this->hours > 0 ? round($this->quantity / (float) $this->hours, 1) : null;
    }

    /** Actual rate as a % of the machine's ideal rate. */
    public function efficiency(): ?int
    {
        $ideal = (float) $this->machine?->ideal_rate;

        return $ideal > 0 && $this->rate() !== null ? (int) round($this->rate() * 100 / $ideal) : null;
    }

    public function typeLabel(): string
    {
        return Product::TYPES[$this->product_type] ?? ucfirst((string) $this->product_type);
    }
}
