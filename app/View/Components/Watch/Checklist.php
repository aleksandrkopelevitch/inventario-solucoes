<?php

namespace App\View\Components\Watch;

use App\Enums\WatchColumn;
use App\Models\DocumentationPage;
use App\Models\WatchItem;
use App\View\Components\Concerns\Renderable;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/** The open questions of one page, ticked and moved together (spec §3.4). */
class Checklist extends Component
{
    use Renderable;

    public const DOM_ID = 'watch-checklist-slot';

    /** @param  array<string, string>  $filters */
    public function __construct(
        public readonly DocumentationPage $page,
        public readonly WatchColumn $column,
        public readonly array $filters = [],
    ) {}

    /** @param  array<string, string>  $filters */
    public static function slot(DocumentationPage $page, WatchColumn $column, array $filters = []): array
    {
        return (new static($page, $column, $filters))->toSlot(self::DOM_ID);
    }

    public function render(): View
    {
        return view('components.watch.checklist', [
            'domId'   => self::DOM_ID,
            'canEdit' => auth()->user()?->can('create', WatchItem::class) ?? false,
            // A question on this list has no owner, so it cannot be under way.
            'columns' => array_filter(WatchColumn::cases(), fn (WatchColumn $column): bool => ! in_array($column, [$this->column, WatchColumn::InProgress], true)),
            'items'   => WatchItem::query()
                ->onBoard()
                ->with('owners:id,name')
                ->where('documentation_page_id', $this->page->getKey())
                ->where('board_column', $this->column)
                ->orderBy('id')
                ->get()
                ->filter->isQuestion(),
        ]);
    }
}
