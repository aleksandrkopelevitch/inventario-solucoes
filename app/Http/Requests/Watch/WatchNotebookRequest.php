<?php

namespace App\Http\Requests\Watch;

use App\Models\WatchItem;
use Illuminate\Foundation\Http\FormRequest;

/** Switching a caderno's watch on or off. */
class WatchNotebookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('administer', WatchItem::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['enabled' => ['required', 'boolean']];
    }
}
