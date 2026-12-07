<?php

namespace App\Http\Requests\Watch;

use App\Models\WatchItem;
use Illuminate\Foundation\Http\FormRequest;

/** Reading the board. Its subclasses change it; all of them carry its filters. */
class WatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', WatchItem::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return WatchFilterRules::rules();
    }

    /** @return array<string, string> */
    public function filters(): array
    {
        return WatchFilterRules::filled($this->validated('filter', []));
    }

    /** `x-forms.chips` submits `field[i][value]` + `[label]`: keep the values. */
    protected function flattenChips(string ...$fields): void
    {
        foreach ($fields as $field) {
            $this->merge([$field => collect((array) $this->input($field))
                ->map(fn ($row) => is_array($row) ? ($row['value'] ?? null) : $row)
                ->filter(fn ($value) => filled($value))
                ->unique()
                ->values()
                ->all()]);
        }
    }
}
