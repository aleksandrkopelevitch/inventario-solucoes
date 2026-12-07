<?php

namespace App\Http\Requests\Watch;

use App\Enums\WatchDismissal;
use Illuminate\Validation\Rule;

class DismissWatchItemRequest extends WatchActionRequest
{
    public function rules(): array
    {
        return [...parent::rules(),
            'reason' => ['required', Rule::enum(WatchDismissal::class)->only(WatchDismissal::choices())],
            'note'   => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return ['reason.required' => 'Escolha o motivo.'];
    }

    public function reason(): WatchDismissal
    {
        return WatchDismissal::from($this->validated('reason'));
    }
}
