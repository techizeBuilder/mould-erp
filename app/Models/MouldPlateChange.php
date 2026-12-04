<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One swap of a mould's plate, with the weight and cavities before and after. */
class MouldPlateChange extends Model
{
    protected $fillable = [
        'old_plate', 'new_plate', 'old_weight_grams', 'new_weight_grams', 'old_cavities', 'new_cavities', 'changed_on', 'remarks',
    ];

    protected function casts(): array
    {
        return [
            'changed_on' => 'date',
            'old_weight_grams' => 'decimal:2',
            'new_weight_grams' => 'decimal:2',
            'old_cavities' => 'integer',
            'new_cavities' => 'integer',
        ];
    }

    public function mould(): BelongsTo
    {
        return $this->belongsTo(Mould::class);
    }

    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
