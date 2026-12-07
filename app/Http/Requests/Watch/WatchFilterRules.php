<?php

namespace App\Http\Requests\Watch;

use App\Enums\WatchKind;
use Illuminate\Validation\Rule;

/** The board's filters, validated the same wherever they arrive. */
final class WatchFilterRules
{
    public const MISSING = ['owner' => 'Responsável', 'date' => 'Data'];

    public const DUE = ['overdue' => 'Vencidos', '30' => 'Próximos 30 dias', '90' => 'Próximos 90 dias'];

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'filter'          => ['nullable', 'array'],
            'filter.search'   => ['nullable', 'string', 'max:120'],
            'filter.kind'     => ['nullable', Rule::enum(WatchKind::class)],
            'filter.missing'  => ['nullable', Rule::in(array_keys(self::MISSING))],
            'filter.owner'    => ['nullable', 'integer'],
            'filter.notebook' => ['nullable', 'integer'],
            'filter.label'    => ['nullable', 'integer'],
            'filter.due'      => ['nullable', Rule::in(array_keys(self::DUE))],
            'filter.state'    => ['nullable', Rule::in(['dismissed'])],
        ];
    }

    /** @return array<string, string> */
    public static function filled(mixed $filters): array
    {
        return array_filter((array) $filters, fn ($value) => filled($value));
    }
}
