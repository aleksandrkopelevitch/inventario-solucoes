<?php

namespace App\View\Components\Watch;

use App\Models\WatchItem;
use App\View\Components\Concerns\ResultsCountSlot;

/** Live counter beside "Acompanhamento": what is still open, or what the filters found. */
class ResultsCount extends ResultsCountSlot
{
    public const DOM_ID = 'watch-count-slot';

    protected function count(): int
    {
        return WatchItem::query()
            ->forState($this->filters)
            ->filter($this->filters)
            ->when($this->filters === [], fn ($query) => $query->open())
            ->count();
    }

    protected function noun(): array
    {
        return $this->filters === [] ? ['em aberto', 'em aberto'] : ['item', 'itens'];
    }
}
