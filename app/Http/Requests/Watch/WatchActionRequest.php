<?php

namespace App\Http\Requests\Watch;

use App\Models\WatchItem;

/** Working on the board: one item when the route names it, else several of them. */
class WatchActionRequest extends WatchRequest
{
    public function authorize(): bool
    {
        $item = $this->route('item');

        return $this->user()?->can(...($item instanceof WatchItem ? ['update', $item] : ['create', WatchItem::class])) ?? false;
    }
}
