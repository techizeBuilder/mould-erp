<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** One product discussed on a follow-up: from Product Master or typed in, optionally with a photo. */
class FollowUpItem extends Model
{
    protected $fillable = ['product_id', 'name', 'quantity', 'note', 'image_path'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function label(): string
    {
        return $this->product ? "{$this->product->code} – {$this->product->name}" : (string) $this->name;
    }

    public function photoUrl(): ?string
    {
        return $this->image_path && Storage::disk('public')->exists($this->image_path) ? asset('storage/'.$this->image_path) : null;
    }

    /** The photo taken for this line, else the Product Master picture. */
    public function imageUrl(): ?string
    {
        return $this->photoUrl() ?? $this->product?->imageUrl();
    }

    /** A copied follow-up shares the file, so it is removed only when no line uses it. */
    public static function deleteFileIfUnused(?string $path): void
    {
        if ($path && ! self::where('image_path', $path)->exists()) {
            Storage::disk('public')->delete($path);
        }
    }
}
