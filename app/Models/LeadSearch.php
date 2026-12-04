<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One Lead Finder run: business types and keywords searched in some cities of a state, one Google query at a time. */
class LeadSearch extends Model
{
    public const STATUSES = [
        'running' => 'Running',
        'done' => 'Finished',
        'limit' => "Stopped: today's limit reached",
        'stopped' => 'Stopped',
        'failed' => 'Failed',
    ];

    protected $fillable = ['business_types', 'keywords', 'state', 'cities', 'queries'];

    protected function casts(): array
    {
        return ['business_types' => 'array', 'keywords' => 'array', 'cities' => 'array', 'queries' => 'array'];
    }

    public function foundLeads(): HasMany
    {
        return $this->hasMany(FoundLead::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isRunning(): bool
    {
        return $this->status === 'running';
    }

    public function progress(): int
    {
        $total = count($this->queries ?? []);

        return $total ? (int) round(min($this->next_query, $total) / $total * 100) : 100;
    }

    public function statusBadge(): string
    {
        return match ($this->status) {
            'running' => 'bg-sky-100 text-sky-800',
            'done' => 'bg-emerald-100 text-emerald-800',
            'limit' => 'bg-amber-100 text-amber-800',
            'failed' => 'bg-red-100 text-red-700',
            default => 'bg-slate-100 text-slate-600',
        };
    }

    /** "Pharma, Cosmetics + 2 keywords" */
    public function summary(): string
    {
        $types = collect($this->business_types ?? [])->map(fn ($t) => Lead::INDUSTRIES[$t] ?? $t);

        return $types->merge($this->keywords ?? [])->join(', ') ?: '—';
    }
}
