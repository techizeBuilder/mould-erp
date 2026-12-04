<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** A machine paused or under maintenance: from the button click until it runs again (ended_at null = still stopped). */
class MachineStoppage extends Model
{
    public const KINDS = ['paused' => 'Paused', 'maintenance' => 'Under Maintenance'];

    protected $fillable = ['machine_id', 'kind', 'started_at', 'ended_at'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    /** Hours of this stoppage that fall inside [$from, $to] (an open stoppage counts until now). */
    public function hoursWithin(Carbon $from, Carbon $to): float
    {
        $start = $this->started_at->max($from);
        $end = ($this->ended_at ?? now())->min($to);

        return $end->greaterThan($start) ? $start->diffInSeconds($end) / 3600 : 0.0;
    }
}
