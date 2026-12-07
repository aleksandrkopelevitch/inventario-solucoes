<?php

namespace App\Models;

use App\Enums\WatchEventType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of an item's history. `text` is PT-BR and written when it happens. */
class WatchItemEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'type', 'text'];

    protected function casts(): array
    {
        return ['type' => WatchEventType::class];
    }

    /** @return BelongsTo<WatchItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(WatchItem::class, 'watch_item_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
