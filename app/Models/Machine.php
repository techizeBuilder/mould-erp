<?php

namespace App\Models;

use App\Models\Concerns\HasGeneratedName;
use App\Models\Concerns\HasMasterCode;
use App\Support\Capacity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Machine extends Model
{
    use HasGeneratedName, HasMasterCode;

    public const CODE_PREFIX = 'MCH';

    public const TYPES = [
        'preform' => 'Preform',
        'blow' => 'Blow Moulding',
        'injection' => 'Injection Moulding',
        'other' => 'Other',
    ];

    /** Type as written at the start of a generated name. */
    public const NAME_TYPES = [
        'preform' => 'Preform Machine',
        'blow' => 'Blow Moulding Machine',
        'injection' => 'Injection Moulding Machine',
        'other' => 'Machine',
    ];

    /** How the machine is operated. */
    public const CATEGORIES = [
        'automatic' => 'Automatic',
        'semi_automatic' => 'Semi Automatic',
        'manual' => 'Manual',
    ];

    public const STATUSES = [
        'active' => 'Active',
        'paused' => 'Paused',
        'maintenance' => 'Under Maintenance',
        'inactive' => 'Inactive',
    ];

    /** How a machine on the production floor is shown. */
    public const FLOOR_STATUSES = [
        'active' => 'Running',
        'paused' => 'Paused',
        'maintenance' => 'Under Maintenance',
    ];

    protected $fillable = [
        'name', 'machine_type', 'machine_category', 'make', 'model_no', 'tonnage', 'cavities',
        'min_capacity_ml', 'max_capacity_ml', 'location', 'status', 'remarks',
    ];

    public function productionEntries(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ProductionEntry::class);
    }

    /** The shift sheets this machine is on (null shift = the single Day sheet when no shifts are set up). */
    public function sheetShiftIds(): \Illuminate\Support\Collection
    {
        return \Illuminate\Support\Facades\DB::table('production_shift_machines')->where('machine_id', $this->id)->pluck('shift_id');
    }

    public function stoppages(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MachineStoppage::class);
    }

    public function floorStatusLabel(): string
    {
        return self::FLOOR_STATUSES[$this->status] ?? $this->statusLabel();
    }

    public function floorStatusTone(): string
    {
        return match ($this->status) {
            'active' => 'bg-emerald-100 text-emerald-800',
            'paused' => 'bg-amber-100 text-amber-800',
            'maintenance' => 'bg-red-100 text-red-800',
            default => 'bg-slate-100 text-slate-600',
        };
    }

    protected function casts(): array
    {
        return [
            'in_production' => 'boolean',
            'ideal_rate' => 'decimal:2',
            'tonnage' => 'decimal:2',
            'cavities' => 'integer',
            'min_capacity_ml' => 'decimal:2',
            'max_capacity_ml' => 'decimal:2',
        ];
    }

    /** e.g. "Preform Machine – 250 T – Haitian MA2500/1000 – 16 Cav – 200 ml – 2 L". */
    public function baseName(): string
    {
        return self::composeName([
            'type' => $this->machine_type,
            'tonnage' => $this->tonnage,
            'make' => $this->make,
            'model_no' => $this->model_no,
            'cavities' => $this->cavities,
            'range' => Capacity::range($this->min_capacity_ml, $this->max_capacity_ml),
        ]);
    }

    /** Mirrored in the machine form's live preview (masters/machines/form). */
    public static function composeName(array $p): string
    {
        $tonnage = ($p['tonnage'] ?? null) !== null && $p['tonnage'] !== '' ? Capacity::trim($p['tonnage']) : null;

        return collect([
            self::NAME_TYPES[$p['type'] ?? ''] ?? 'Machine',
            $tonnage ? "{$tonnage} T" : null,
            collect([$p['make'] ?? null, $p['model_no'] ?? null])->map(fn ($v) => trim((string) $v))->filter()->join(' '),
            ($c = $p['cavities'] ?? null) ? "{$c} Cav" : null,
            $p['range'] ?? null,
        ])->filter()->join(' – ');
    }

    public function moulds(): BelongsToMany
    {
        return $this->belongsToMany(Mould::class);
    }

    public function typeLabel(): ?string
    {
        return self::TYPES[$this->machine_type] ?? null;
    }

    public function categoryLabel(): ?string
    {
        return self::CATEGORIES[$this->machine_category] ?? null;
    }

    /** Whether a bottle of $ml fits the machine's supported size range (unknown range = fits). */
    public function supportsCapacity(float|string|null $ml): bool
    {
        if ($ml === null) {
            return true;
        }

        return ($this->min_capacity_ml === null || $ml >= $this->min_capacity_ml)
            && ($this->max_capacity_ml === null || $ml <= $this->max_capacity_ml);
    }
}
