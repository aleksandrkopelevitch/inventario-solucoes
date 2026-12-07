<?php

namespace App\View\Components\Watch;

use App\Models\WatchItem;
use App\View\Components\Concerns\Renderable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\View\Component;

/** "Fora do critério", by page: what is still on the board and waits for an answer, then what is already out. */
class Outside extends Component
{
    use Renderable;

    public const DOM_ID = 'watch-outside-slot';

    /** As many as one answer may carry (ReviewOutsideRequest, and PHP's own limit of fields). */
    private const PER_REVIEW = 400;

    public static function slot(): array
    {
        return (new static)->toSlot(self::DOM_ID);
    }

    public function render(): View
    {
        return view('components.watch.outside', [
            'domId'   => self::DOM_ID,
            'canEdit' => auth()->user()?->can('create', WatchItem::class) ?? false,
            'review'  => $this->byPage(WatchItem::query()->outside()->limit(self::PER_REVIEW)),
            'out'     => $this->byPage(WatchItem::query()->setAside()),
        ]);
    }

    /**
     * @param  Builder<WatchItem>  $items
     * @return Collection<int, Collection<int, WatchItem>>
     */
    private function byPage(Builder $items): Collection
    {
        return $items
            ->with('page:id,notebook_id,title,slug', 'page.notebook:id,name,slug,published_at')
            ->orderBy('id')
            ->get()
            ->filter(fn (WatchItem $item): bool => $item->page !== null)
            ->groupBy('documentation_page_id')
            ->sortBy(fn (Collection $list): array => [$list->first()->page->notebook->name, $list->first()->page->title]);
    }
}
