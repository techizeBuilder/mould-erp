<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A bill photo uploaded at the gate, waiting for accounts to enter it in the books. */
class BillUpload extends Model
{
    public const DIRECTIONS = [
        'payable' => 'Supplier bill – we have to pay',
        'receivable' => 'Our sale bill – customer has to pay',
    ];

    public const STATUSES = [
        'new' => 'New',
        'checked' => 'Checked',
        'entered' => 'Entered in books',
        'rejected' => 'Rejected',
    ];

    protected $fillable = ['direction', 'party_name', 'ledger_id', 'bill_number', 'bill_date', 'amount', 'note', 'status', 'review_note'];

    protected function casts(): array
    {
        return [
            'uploaded_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'bill_date' => 'date',
            'amount' => 'decimal:2',
            'ai_data' => 'array',
            'ai_read_at' => 'datetime',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function ledger(): BelongsTo
    {
        return $this->belongsTo(Ledger::class);
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    /** The bill type it becomes in the books. */
    public function voucherType(): string
    {
        return $this->direction === 'payable' ? 'purchase' : 'sales';
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }

    public function directionLabel(): string
    {
        return $this->direction === 'payable' ? 'To pay' : 'To receive';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? (string) $this->status;
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            'new' => 'bg-amber-50 text-amber-700',
            'checked' => 'bg-sky-50 text-sky-700',
            'entered' => 'bg-emerald-50 text-emerald-700',
            default => 'bg-red-50 text-red-700',
        };
    }

    /** How the AI reading went, for a small badge: [label, tone], or null when AI is off. */
    public function aiBadge(): ?array
    {
        return match ($this->ai_status) {
            'reading' => ['Reading photo…', 'bg-sky-50 text-sky-700'],
            'done' => $this->ai_error
                ? ['Not a bill?', 'bg-red-50 text-red-700']
                : (($this->ai_data['confidence'] ?? null) === 'low' ? ['Read by AI · check', 'bg-amber-50 text-amber-700'] : ['Read by AI', 'bg-violet-50 text-violet-700']),
            'failed' => ['Could not read', 'bg-red-50 text-red-700'],
            default => null,
        };
    }

    /** The party as best known: the account picked on review, else what was typed at the gate. */
    public function partyName(): ?string
    {
        return $this->ledger?->name ?? $this->party_name;
    }
}
