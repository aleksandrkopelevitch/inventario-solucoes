<?php

namespace App\Http\Requests\Watch;

use App\Models\WatchLabel;
use Carbon\CarbonImmutable;

/** Owners, labels and date: the whole set each time, so an absent chip is a removed one. */
class UpdateWatchItemRequest extends WatchActionRequest
{
    protected function prepareForValidation(): void
    {
        $this->flattenChips('owners', 'labels');
    }

    public function rules(): array
    {
        return [...parent::rules(),
            'owners'   => ['array', 'max:10'],
            'owners.*' => ['integer', 'exists:people,id'],
            'labels'   => ['array', 'max:10'],
            'labels.*' => ['string', 'max:' . WatchLabel::MAX_LENGTH],
            'due'      => ['nullable', 'date_format:Y-m-d', 'after:2000-01-01'],
        ];
    }

    public function messages(): array
    {
        return [
            'owners.*.exists' => 'Uma das pessoas escolhidas não existe mais.',
            'labels.*.max'    => 'Uma etiqueta tem no máximo ' . WatchLabel::MAX_LENGTH . ' caracteres.',
            'due.date_format' => 'Informe uma data válida.',
            'due.after'       => 'Informe uma data válida.',
        ];
    }

    /** @return list<int> */
    public function owners(): array
    {
        return array_map(intval(...), $this->validated('owners', []));
    }

    /** @return list<string> */
    public function labels(): array
    {
        return $this->validated('labels', []);
    }

    /** At 9 a.m. for the reader, like the dates read off a page (DateLiteral). */
    public function due(): ?CarbonImmutable
    {
        $due = $this->validated('due');

        return $due === null ? null : CarbonImmutable::parse($due, (string) config('app.display_timezone'))->setTime(9, 0)->utc();
    }
}
