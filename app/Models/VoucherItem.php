<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line on a sale or purchase bill: a Product Master product or a free description, qty × rate. */
class VoucherItem extends Model
{
    public $timestamps = false;

    /** Units a bill line can be in: the product units, plus kg for material and nos for anything else. */
    public const UNITS = Product::UNITS + ['kg' => 'Kg', 'nos' => 'Nos'];

    protected $fillable = ['product_id', 'product_code', 'description', 'detail', 'hsn_code', 'quantity', 'unit', 'rate', 'amount', 'sort'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'rate' => 'decimal:3', 'amount' => 'decimal:2'];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function unitLabel(): string
    {
        return self::UNITS[$this->unit] ?? (string) $this->unit;
    }

    /** As the bill form's line fields expect it. */
    public function toFormRow(): array
    {
        return [
            'product_id' => $this->product_id,
            'product_title' => $this->description,
            'product_meta' => $this->product_code,
            'description' => $this->description,
            'detail' => $this->detail,
            'hsn_code' => $this->hsn_code,
            'quantity' => (float) $this->quantity,
            'unit' => $this->unit,
            'rate' => (float) $this->rate,
        ];
    }
}
