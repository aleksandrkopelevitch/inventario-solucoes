<?php

namespace App\View\Components\Watch;

use App\Enums\WatchKind;
use App\Http\Requests\Watch\WatchFilterRules;
use App\Models\Notebook;
use App\Models\Person;
use App\Models\WatchLabel;
use App\View\Components\Concerns\FilterChipsSlot;

/** Chips for the board's active filters, each individually removable. */
class FilterChips extends FilterChipsSlot
{
    public const DOM_ID = 'watch-chips-slot';

    protected function formId(): string
    {
        return 'watch-filter-form';
    }

    protected function indexUrl(): string
    {
        return route('watch.index');
    }

    protected function chips(): array
    {
        $of = fn (string $key): string => (string) ($this->filters[$key] ?? '');

        $chips = [
            'search'   => ['Busca', fn () => $of('search'), 'slate', 'magnifying-glass'],
            'kind'     => ['Tipo', fn () => WatchKind::tryFrom($of('kind'))?->label(), 'teal', 'tag'],
            'missing'  => ['Falta', fn () => WatchFilterRules::MISSING[$of('missing')] ?? null, 'amber', 'question-mark-circle'],
            'owner'    => ['Responsável', fn () => Person::query()->whereKey($of('owner'))->value('name'), 'blue', 'user'],
            'notebook' => ['Caderno', fn () => Notebook::query()->whereKey($of('notebook'))->value('name'), 'emerald', 'book-open'],
            'label'    => ['Etiqueta', fn () => WatchLabel::query()->whereKey($of('label'))->value('name'), 'indigo', 'hashtag'],
            'due'      => ['Prazo', fn () => WatchFilterRules::DUE[$of('due')] ?? null, 'rose', 'calendar'],
            'state'    => ['Situação', fn () => 'Descartados', 'slate', 'archive-box'],
        ];

        return collect($chips)
            ->filter(fn (array $chip, string $key): bool => filled($this->filters[$key] ?? null))
            ->map(fn (array $chip, string $key): array => $this->chip("filter[{$key}]", $chip[0], $chip[1]() ?? $of($key), $chip[2], $chip[3]))
            ->values()
            ->all();
    }
}
