<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A WhatsApp number we chat with, linked to a customer or lead with the same mobile when there is one. */
class WaContact extends Model
{
    protected $fillable = ['wa_id', 'name', 'profile_name', 'customer_id', 'lead_id'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'last_incoming_at' => 'datetime'];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(WaMessage::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function displayName(): string
    {
        return $this->name ?: $this->customer?->company_name ?: $this->lead?->company_name ?: $this->profile_name ?: $this->prettyNumber();
    }

    /** +91 98765 43210 */
    public function prettyNumber(): string
    {
        $n = $this->wa_id;

        return strlen($n) === 12 && str_starts_with($n, '91') ? '+91 '.substr($n, 2, 5).' '.substr($n, 7) : '+'.$n;
    }

    public function initials(): string
    {
        $words = preg_split('/\s+/', trim(preg_replace('/[^\pL\s]/u', '', $this->displayName())));

        return mb_strtoupper(collect($words)->filter()->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->join('')) ?: '#';
    }

    /** WhatsApp lets a business send free-form messages only within 24 hours of the customer's last message. */
    public function windowOpen(): bool
    {
        return $this->last_incoming_at && $this->last_incoming_at->gt(now()->subDay());
    }

    public function windowClosesAt(): ?\Illuminate\Support\Carbon
    {
        return $this->last_incoming_at?->copy()->addDay();
    }
}
