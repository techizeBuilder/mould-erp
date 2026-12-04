<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Approved pieces packed: how many, in what (packing material from Inventory) and where they are stored. */
class Packing extends Model
{
    protected $fillable = ['packed_on', 'product_id', 'product_type', 'quantity', 'packs', 'pieces_per_pack', 'storage_place', 'sales_order_id', 'remarks'];

    protected function casts(): array
    {
        return ['packed_on' => 'date', 'quantity' => 'integer', 'packs' => 'integer', 'pieces_per_pack' => 'integer'];
    }

    public function code(): string
    {
        return 'PACK-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function lots(): HasMany
    {
        return $this->hasMany(PackingLot::class);
    }

    public function materials(): HasMany
    {
        return $this->hasMany(PackingMaterial::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
