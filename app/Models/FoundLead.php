<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A business Lead Finder found on Google Maps, waiting to be added to Leads or ignored. */
class FoundLead extends Model
{
    public const STATUSES = ['new' => 'New', 'added' => 'Added to Leads', 'ignored' => 'Ignored'];

    protected $fillable = [
        'lead_search_id', 'place_id', 'name', 'category', 'business_type', 'keyword', 'phone', 'website', 'address', 'city', 'state',
        'pincode', 'rating', 'reviews', 'maps_url', 'lat', 'lng',
    ];

    protected function casts(): array
    {
        return ['rating' => 'float'];
    }

    public function search(): BelongsTo
    {
        return $this->belongsTo(LeadSearch::class, 'lead_search_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function scopeFoundToday(Builder $query): void
    {
        $query->where('created_at', '>=', today());
    }

    /** The last 10 digits of the phone, to match leads and customers already on file. */
    public function phoneKey(): ?string
    {
        return static::phoneKeyOf($this->phone);
    }

    public static function phoneKeyOf(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        return strlen($digits) >= 10 ? substr($digits, -10) : null;
    }
}
