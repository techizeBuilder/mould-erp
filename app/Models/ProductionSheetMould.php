<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One mould a machine used in a shift on a date, as entered on the production sheet. */
class ProductionSheetMould extends Model
{
    protected $fillable = ['produced_on', 'shift_id', 'machine_id', 'mould_id', 'created_by'];

    protected function casts(): array
    {
        return ['produced_on' => 'date'];
    }

    public function mould(): BelongsTo
    {
        return $this->belongsTo(Mould::class);
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }
}
