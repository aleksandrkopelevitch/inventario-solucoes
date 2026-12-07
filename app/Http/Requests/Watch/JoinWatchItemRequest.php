<?php

namespace App\Http\Requests\Watch;

use App\Models\WatchItem;
use Illuminate\Validation\Rule;

/** The other card must still be one: open, not joined to anything, and not this one. */
class JoinWatchItemRequest extends WatchActionRequest
{
    public function rules(): array
    {
        return [...parent::rules(),
            'other' => ['required', 'integer', Rule::notIn([$this->route('item')->getKey()]), Rule::exists('watch_items', 'id')
                ->whereNull('joined_to_id')->whereNull('completed_at')->whereNull('dismissed_at')],
        ];
    }

    public function messages(): array
    {
        return ['other.*' => 'Esse item não pode mais ser juntado.'];
    }

    public function other(): WatchItem
    {
        return WatchItem::query()->findOrFail($this->validated('other'));
    }
}
