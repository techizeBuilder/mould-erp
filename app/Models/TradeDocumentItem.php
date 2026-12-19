<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of a credit note, debit note, purchase order or delivery note. */
class TradeDocumentItem extends Model
{
    public $timestamps = false;

    public const UNITS = VoucherItem::UNITS + ['set' => 'Set', 'box' => 'Box'];

    protected $fillable = ['product_id', 'description', 'detail', 'hsn_code', 'due_on', 'quantity', 'unit', 'rate', 'amount', 'gst_rate', 'sort'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'quantity' => 'decimal:3', 'rate' => 'decimal:3', 'amount' => 'decimal:2', 'gst_rate' => 'decimal:2'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(TradeDocument::class, 'trade_document_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function toFormRow(): array
    {
        return [
            'product_id' => $this->product_id,
            'description' => $this->description,
            'detail' => $this->detail,
            'hsn_code' => $this->hsn_code,
            'due_on' => $this->due_on?->format('Y-m-d'),
            'quantity' => $this->quantity === null ? null : (float) $this->quantity,
            'unit' => $this->unit,
            'rate' => $this->rate === null ? null : (float) $this->rate,
            'amount' => (float) $this->amount,
            'gst_rate' => (float) $this->gst_rate,
        ];
    }
}
