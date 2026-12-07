<?php

namespace App\Models;

use App\Support\CategoryPalette;
use App\Support\Fold;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A label on the watch's board: a project, an area, a vendor. It filters and never moves an item. */
class WatchLabel extends Model
{
    public const MAX_LENGTH = 40;

    protected $fillable = ['name', 'color'];

    protected static function booted(): void
    {
        static::saving(fn (self $label) => $label->folded = self::fold($label->name));
        static::creating(fn (self $label) => $label->color ??= CategoryPalette::familyFor($label->folded ?? self::fold($label->name)));
    }

    /** The label of that name, whatever its capitals and accents, created if there is none. */
    public static function named(string $name): self
    {
        return self::query()->where('folded', self::fold($name))->first() ?? self::create(['name' => trim($name)]);
    }

    public static function fold(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', Fold::text($name)));
    }

    /** @return BelongsToMany<WatchItem, $this> */
    public function items(): BelongsToMany
    {
        return $this->belongsToMany(WatchItem::class, 'watch_item_label');
    }

    public function chipClass(): string
    {
        return CategoryPalette::chipClassForFamily($this->color);
    }
}
