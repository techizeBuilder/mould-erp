<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Hash;

/** A one-time code mailed to a customer so they can check the employee sent to collect a payment. */
class CollectionOtp extends Model
{
    /** How long a code stays usable. */
    public const VALID_HOURS = 48;

    /** Wrong codes allowed before the code is locked and a new one must be sent. */
    public const MAX_ATTEMPTS = 5;

    protected $fillable = ['bill_id', 'ledger_id', 'employee_id', 'amount', 'email'];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'expires_at' => 'datetime',
            'verified_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'bill_id');
    }

    public function ledger(): BelongsTo
    {
        return $this->belongsTo(Ledger::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'receipt_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Sent and not yet used up: still waiting to be verified, or verified but no receipt recorded yet. */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('cancelled_at')->whereNull('receipt_id')
            ->where(fn ($q) => $q->whereNotNull('verified_at')->orWhere('expires_at', '>', now()));
    }

    /** Sets a fresh random 6-digit code (stored hashed) and returns it, to be mailed once. */
    public function issueCode(): string
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->code_hash = Hash::make($code);
        $this->attempts = 0;
        $this->expires_at = now()->addHours(self::VALID_HOURS);

        return $code;
    }

    public function checkCode(string $code): bool
    {
        return Hash::check(preg_replace('/\D/', '', $code), $this->code_hash);
    }

    public function status(): string
    {
        return match (true) {
            (bool) $this->receipt_id => 'collected',
            (bool) $this->cancelled_at => 'cancelled',
            (bool) $this->verified_at => 'verified',
            $this->attempts >= self::MAX_ATTEMPTS => 'locked',
            $this->expires_at->isPast() => 'expired',
            default => 'sent',
        };
    }

    public function statusLabel(): string
    {
        return [
            'collected' => 'Collected',
            'cancelled' => 'Cancelled',
            'verified' => 'Verified',
            'locked' => 'Locked (too many wrong codes)',
            'expired' => 'Expired',
            'sent' => 'OTP sent',
        ][$this->status()];
    }

    public function statusTone(): string
    {
        return match ($this->status()) {
            'collected', 'verified' => 'bg-emerald-50 text-emerald-700',
            'sent' => 'bg-sky-50 text-sky-700',
            'locked', 'expired' => 'bg-red-50 text-red-700',
            default => 'bg-slate-100 text-slate-600',
        };
    }
}
