<?php

namespace App\Http\Requests\Watch;

use App\Enums\WatchKind;
use Illuminate\Validation\Rule;

/** An item no page has: somebody types it. */
class StoreWatchItemRequest extends UpdateWatchItemRequest
{
    public function rules(): array
    {
        return [...parent::rules(),
            'title'        => ['required', 'string', 'max:160'],
            'kind'         => ['required', Rule::in([WatchKind::Task->value, WatchKind::Expiration->value])],
            'instructions' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [...parent::messages(), 'title.required' => 'Diga o que precisa ser feito.'];
    }

    /** @return array<string, mixed> */
    public function item(): array
    {
        $instructions = $this->validated('instructions');

        return [...$this->safe(['title', 'kind']), 'instructions' => filled($instructions) ? [$instructions] : null];
    }
}
