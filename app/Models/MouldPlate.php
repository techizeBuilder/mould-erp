<?php

namespace App\Models;

use App\Support\Capacity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A plate that can be fitted in a mould, with the weight and cavities it gives. */
class MouldPlate extends Model
{
    /** Posted as plate_id to add a new plate by name. */
    public const NEW = '__new';

    protected $fillable = ['name', 'mould_type', 'weight_grams', 'cavities'];

    protected function casts(): array
    {
        return ['weight_grams' => 'decimal:2', 'cavities' => 'integer'];
    }

    public function moulds(): HasMany
    {
        return $this->hasMany(Mould::class, 'plate_id');
    }

    /** e.g. "18 g · 2 cav". */
    public function specLabel(): string
    {
        return collect([
            $this->weight_grams !== null ? Capacity::trim($this->weight_grams).' g' : null,
            $this->cavities ? "{$this->cavities} cav" : null,
        ])->filter()->join(' · ');
    }

    /** Plates for the dropdown. The form shows only those that suit the chosen mould type. */
    public static function options()
    {
        return self::orderBy('name')->get();
    }
}
