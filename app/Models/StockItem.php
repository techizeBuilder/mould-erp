<?php

namespace App\Models;

use App\Models\Concerns\HasMasterCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something kept in stock: a raw material, a finished product, packing or a consumable. */
class StockItem extends Model
{
    use HasMasterCode;

    public const CODE_PREFIX = 'STK';

    public const KINDS = [
        'raw_material' => 'Raw Material',
        'finished' => 'Finished Goods',
        'packing' => 'Packing Material',
        'consumable' => 'Consumables & Spares',
        'reusable' => 'Reusable (Semi-rejected)',
    ];

    public const UNITS = ['kg' => 'Kg', 'pcs' => 'Pieces', 'pack' => 'Pack', 'carton' => 'Carton', 'bag' => 'Bag', 'nos' => 'Nos', 'ltr' => 'Litre'];

    public const STATUSES = ['active' => 'Active', 'inactive' => 'Inactive'];

    protected $fillable = ['name', 'kind', 'material', 'product_id', 'reusable_product_id', 'unit', 'reorder_level', 'reorder_qty', 'status', 'remarks'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'reorder_level' => 'decimal:3', 'reorder_qty' => 'decimal:3'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function purchaseRequests(): HasMany
    {
        return $this->hasMany(PurchaseRequest::class);
    }

    /** At or below the reorder level (only items that have one). */
    public function scopeLow(Builder $query): void
    {
        $query->where('status', 'active')->where('reorder_level', '>', 0)->whereColumn('quantity', '<=', 'reorder_level');
    }

    public function isLow(): bool
    {
        return $this->status === 'active' && (float) $this->reorder_level > 0 && (float) $this->quantity <= (float) $this->reorder_level;
    }

    /** The raw material a product is made of, from Product Master's material. */
    public static function rawFor(?string $material): ?self
    {
        return $material ? self::where('kind', 'raw_material')->where('material', $material)->where('status', 'active')->orderBy('id')->first() : null;
    }

    /** The finished-goods item for a product, created the first time it's needed. */
    public static function forProduct(Product $product): self
    {
        return self::firstOrCreate(['product_id' => $product->id], [
            'name' => $product->name ?: $product->code, 'kind' => 'finished', 'unit' => $product->unit ?: 'pcs', 'status' => 'active',
        ]);
    }

    /** The "Reusable – <product>" item that semi-rejected pieces from Quality Check go into, created the first time it is needed. */
    public static function reusableFor(Product $product): self
    {
        return self::firstOrCreate(['reusable_product_id' => $product->id], [
            'name' => self::reusableName($product), 'kind' => 'reusable', 'unit' => 'pcs', 'status' => 'active',
        ]);
    }

    public static function reusableName(Product $product): string
    {
        return 'Reusable – '.($product->name ?: $product->code);
    }

    public function reusableOf(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'reusable_product_id');
    }

    /** How much more to buy to get back above the reorder level. */
    /** Raw material, packing and consumables are bought; finished goods only when the product is a trading one. */
    public function isBought(): bool
    {
        return ! in_array($this->kind, ['finished', 'reusable'], true) || $this->product?->business_type === 'trading';
    }

    /** Items Purchase can be asked to buy. */
    public function scopeBuyable(Builder $query): void
    {
        $query->where(fn ($q) => $q->whereNotIn('kind', ['finished', 'reusable'])
            ->orWhereHas('product', fn ($p) => $p->where('business_type', 'trading')));
    }

    public function suggestedOrderQty(): float
    {
        $short = max(0, (float) $this->reorder_level - (float) $this->quantity);

        return round(max((float) $this->reorder_qty, $short), 3);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function unitLabel(): string
    {
        return self::UNITS[$this->unit] ?? $this->unit;
    }

    public static function qty(float|string|null $qty): string
    {
        $qty = round((float) $qty, 3);

        return rtrim(rtrim(number_format($qty, 3, '.', ','), '0'), '.');
    }
}
