<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One QR scan by an employee, accepted or not, with exactly what they were shown. */
class AttendanceScan extends Model
{
    public $timestamps = false;

    protected $fillable = ['employee_id', 'qr_code_id', 'scanned_at', 'result', 'reason', 'message', 'ip', 'user_agent'];

    protected function casts(): array
    {
        return ['scanned_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function resultLabel(): string
    {
        return ['in' => 'In', 'out' => 'Out', 'rejected' => 'Not marked'][$this->result] ?? $this->result;
    }

    public function resultTone(): string
    {
        return $this->result === 'rejected' ? 'bg-red-50 text-red-700' : 'bg-emerald-50 text-emerald-700';
    }
}
