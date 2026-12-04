<?php

namespace App\Models;

use App\Models\Concerns\HasGeneratedName;
use App\Models\Concerns\HasMasterCode;
use App\Support\Capacity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A neck finish. One serial number means one exact set of parameters: identical necks are
 * refused, and a neck already on a mould or product can't change, so a product's neck can
 * never shift underneath its serial number. A different neck is a new record.
 */
class Neck extends Model
{
    use HasGeneratedName, HasMasterCode;

    public const CODE_PREFIX = 'NCK';

    /** Form value meaning "add a new neck". */
    public const NEW = '__new';

    public const STATUSES = [
        'active' => 'Active',
        'inactive' => 'Inactive',
    ];

    /** Standard neck types offered in the dropdown; "Other" lets any other type be typed. */
    public const TYPES = ['Short Neck', 'Long Neck', 'Pet Cap'];

    /** Form value meaning "Other – type a new neck type". */
    public const OTHER = '__other';

    /**
     * The parameters that make a neck what it is. (Inner / outer diameter are no longer used;
     * their old values stay in the table but no longer count.)
     */
    public const SPEC_FIELDS = ['neck_size_mm', 'neck_type', 'neck_height_mm'];

    protected $fillable = ['neck_size_mm', 'neck_type', 'neck_height_mm', 'status', 'remarks'];

    protected function casts(): array
    {
        return [
            'neck_size_mm' => 'decimal:2',
            'neck_height_mm' => 'decimal:2',
        ];
    }

    public function moulds(): HasMany
    {
        return $this->hasMany(Mould::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function baseName(): string
    {
        return self::composeName($this->only(self::SPEC_FIELDS)) ?: 'Neck';
    }

    /** e.g. "28 mm Short Neck – H 21 mm". Mirrored by the preview in masters/necks/form. */
    public static function composeName(array $p): string
    {
        $num = fn ($key) => (float) ($p[$key] ?? 0) > 0 ? Capacity::trim($p[$key]).' mm' : null;

        return collect([
            collect([$num('neck_size_mm'), trim((string) ($p['neck_type'] ?? '')) ?: null])->filter()->join(' '),
            ($v = $num('neck_height_mm')) ? "H $v" : null,
        ])->filter()->join(' – ');
    }

    /** The standard types, then other types already in use (so earlier necks keep theirs). */
    public static function typeOptions(): array
    {
        $standard = array_map('strtolower', self::TYPES);
        $used = self::whereNotNull('neck_type')->where('neck_type', '!=', '')->distinct()->orderBy('neck_type')->pluck('neck_type')
            ->reject(fn ($type) => in_array(strtolower($type), $standard, true));

        return array_values(array_merge(self::TYPES, $used->all()));
    }

    /** A typed type that matches a known one (any case / spacing) uses that one's spelling. */
    public static function normalizeType(?string $type): ?string
    {
        $type = preg_replace('/\s+/', ' ', trim((string) $type));
        if ($type === '') {
            return null;
        }

        foreach (self::typeOptions() as $known) {
            if (strcasecmp($known, $type) === 0) {
                return $known;
            }
        }

        return $type;
    }

    /** The neck with exactly these parameters, if there is one. */
    public static function findMatching(array $spec, ?int $exceptId = null): ?self
    {
        $query = self::query()->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId));

        foreach (self::SPEC_FIELDS as $field) {
            $value = $spec[$field] ?? null;
            $value === null || $value === '' ? $query->whereNull($field) : $query->where($field, $value);
        }

        return $query->orderBy('id')->first();
    }

    public static function findOrCreateBySpec(array $spec, ?int $createdBy = null): self
    {
        $spec = array_intersect_key($spec, array_flip(self::SPEC_FIELDS));
        $neck = self::findMatching($spec);

        if (! $neck) {
            $neck = new self($spec + ['status' => 'active']);
            $neck->created_by = $createdBy;
            $neck->save();
        }

        return $neck;
    }

    public function isUsed(): bool
    {
        return $this->moulds()->exists() || $this->products()->exists();
    }
}
