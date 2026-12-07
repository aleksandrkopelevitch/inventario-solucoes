<?php

namespace App\Http\Requests\Watch;

use Illuminate\Validation\Rule;

/** "Possivelmente antigos": a whole page still counts, or no longer does. */
class StaleWatchPageRequest extends WatchActionRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'keep' => ['required', Rule::in(['0', '1'])]];
    }

    public function keeps(): bool
    {
        return $this->validated('keep') === '1';
    }
}
