<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Designation extends Model
{
    public const STATUSES = [
        'active' => 'Active',
        'inactive' => 'Inactive',
    ];

    protected $fillable = ['name', 'description', 'status'];

    /** Active designations, plus the one a sub-admin already has. */
    public function scopeSelectable(Builder $query, ?int $currentId = null): void
    {
        $query->where(fn (Builder $q) => $q->where('status', 'active')->when($currentId, fn (Builder $q) => $q->orWhere('id', $currentId)));
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
