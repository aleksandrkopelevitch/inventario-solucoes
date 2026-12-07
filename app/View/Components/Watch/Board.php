<?php

namespace App\View\Components\Watch;

use App\Enums\WatchColumn;
use App\Models\WatchItem;
use App\View\Components\Concerns\Renderable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\View\Component;

/**
 * The items grouped by column, in `boardOrder()`. The open questions of one page are
 * one row. Kanban and list are this same markup: the view is the browser's choice.
 */
class Board extends Component
{
    use Renderable;

    public const DOM_ID = 'watch-board-slot';

    /** @param  array<string, string>  $filters */
    public function __construct(public readonly array $filters = []) {}

    /** @param  array<string, string>  $filters */
    public static function slot(array $filters = []): array
    {
        return (new static($filters))->toSlot(self::DOM_ID);
    }

    public function render(): View
    {
        $dismissed = ($this->filters['state'] ?? null) === 'dismissed';

        $items = WatchItem::query()
            ->forState($this->filters)
            ->filter($this->filters)
            ->with(['owners:id,name', 'labels', 'page:id,notebook_id,title,slug', 'page.notebook:id,name,slug', 'joined:id,joined_to_id'])
            ->orderBy('id')
            ->get()
            ->sortBy(fn (WatchItem $item): array => $item->boardOrder());

        $columns = $dismissed ? [] : WatchColumn::cases();

        return view('components.watch.board', [
            'domId'     => self::DOM_ID,
            'filters'   => $this->filters,
            'canEdit'   => auth()->user()?->can('create', WatchItem::class) ?? false,
            'filtered'  => $this->filters !== [],
            'total'     => $items->count(),
            'dismissed' => $dismissed ? $items->sortByDesc('dismissed_at') : null,
            'groups'    => array_map(function (WatchColumn $column) use ($items): array {
                $inColumn = $items->filter(fn (WatchItem $item): bool => $item->board_column === $column);

                return ['column' => $column, 'count' => $inColumn->count(), 'rows' => self::rows($inColumn)];
            }, $columns),
        ]);
    }

    /**
     * @param  Collection<int, WatchItem>  $items
     * @return list<WatchItem|Collection<int, WatchItem>> an item, or a page's checklist
     */
    private static function rows(Collection $items): array
    {
        $lists = $items->filter->isQuestion()->groupBy('documentation_page_id')->filter(fn (Collection $list): bool => $list->count() > 1);

        $single = $items->reject(fn (WatchItem $item): bool => $item->isQuestion() && $lists->has($item->documentation_page_id));

        return [...$single->values()->all(), ...$lists->values()->all()];
    }
}
