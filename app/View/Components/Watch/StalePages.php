<?php

namespace App\View\Components\Watch;

use App\Models\WatchItem;
use App\View\Components\Concerns\Renderable;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/** "Possivelmente antigos", by page: whoever knows the page answers for all of it at once. */
class StalePages extends Component
{
    use Renderable;

    public const DOM_ID = 'watch-stale-slot';

    public static function slot(): array
    {
        return (new static)->toSlot(self::DOM_ID);
    }

    public function render(): View
    {
        return view('components.watch.stale-pages', [
            'domId'   => self::DOM_ID,
            'canEdit' => auth()->user()?->can('create', WatchItem::class) ?? false,
            'pages'   => WatchItem::query()
                ->watched()
                ->stale()
                ->with('page:id,notebook_id,title,slug', 'page.notebook:id,name,slug,published_at')
                ->orderBy('id')
                ->get()
                ->filter(fn (WatchItem $item): bool => $item->page !== null)
                ->groupBy('documentation_page_id')
                ->sortBy(fn ($items) => [$items->first()->page->notebook->name, $items->first()->page->title]),
        ]);
    }
}
