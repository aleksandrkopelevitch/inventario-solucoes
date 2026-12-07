<?php

namespace App\View\Components\Watch;

use App\Enums\WatchColumn;
use App\Enums\WatchDismissal;
use App\Enums\WatchKind;
use App\Enums\WatchOrigin;
use App\Models\Solution;
use App\Models\WatchItem;
use App\Support\Watch\SimilarItems;
use App\View\Components\Concerns\Renderable;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/** One item, whole: what the page says, what people decided, and what happened to it. */
class ItemPanel extends Component
{
    use Renderable;

    public const DOM_ID = 'watch-item-slot';

    /** @param  array<string, string>  $filters */
    public function __construct(public readonly WatchItem $item, public readonly array $filters = []) {}

    /** @param  array<string, string>  $filters */
    public static function slot(WatchItem $item, array $filters = []): array
    {
        return (new static($item, $filters))->toSlot(self::DOM_ID);
    }

    public function render(): View
    {
        $user = auth()->user();
        $this->item->loadMissing(['owners', 'labels', 'page.notebook', 'solution', 'events.user', 'joined.page.notebook', 'joinedTo', 'heldBy.notebook', 'heldBy.page']);
        $canEdit = $user?->can('update', $this->item) ?? false;

        return view('components.watch.item-panel', [
            'domId'     => self::DOM_ID,
            'canEdit'   => $canEdit,
            'teachable' => $canEdit && $this->item->dismissed_reason === WatchDismissal::NotATask && $this->item->origin === WatchOrigin::Extracted
                && $this->item->page !== null && $this->item->heldBy === null,
            'columns'    => WatchColumn::cases(),
            'dismissals' => WatchDismissal::choices(),
            'stale'      => WatchItem::query()->stale()->whereKey($this->item->getKey())->exists(),
            'similar'    => $canEdit ? SimilarItems::of($this->item) : collect(),
            // Live, and only for whoever may open the catalog.
            'ownerless' => $this->item->kind === WatchKind::OwnerlessSolutions && ($user?->can('viewAny', Solution::class) ?? false)
                ? Solution::query()->ownerless()->orderBy('name')->get(['id', 'name', 'slug'])
                : collect(),
        ]);
    }
}
