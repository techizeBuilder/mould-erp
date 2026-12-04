<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** The QR code put up at the gate. Making a new one retires the old, so a lost or copied print stops working. */
class AttendanceQrCode extends Model
{
    protected $fillable = ['label'];

    protected function casts(): array
    {
        return ['revoked_at' => 'datetime'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function current(): ?self
    {
        return self::whereNull('revoked_at')->latest('id')->first();
    }

    /** Retires the current code(s) and issues a fresh one. */
    public static function issue(?User $by, string $label = 'Main gate'): self
    {
        self::whereNull('revoked_at')->update(['revoked_at' => now()]);

        $code = new self(['label' => $label]);
        $code->token = Str::random(40);
        $code->created_by = $by?->id;
        $code->save();

        return $code;
    }

    public function scanUrl(): string
    {
        return route('staff.scan', $this->token);
    }
}
