<?php

namespace App\Http\Requests\Watch;

/** "Fora do critério": which of the listed items leave the board. The others stay, confirmed. */
class ReviewOutsideRequest extends WatchActionRequest
{
    public function rules(): array
    {
        return [...parent::rules(),
            'shown'   => ['required', 'array', 'max:500'],
            'shown.*' => ['integer'],
            'items'   => ['nullable', 'array', 'max:500'],
            'items.*' => ['integer'],
        ];
    }

    /** @return list<int> */
    public function ids(string $field): array
    {
        return array_map('intval', array_values($this->validated($field) ?? []));
    }
}
