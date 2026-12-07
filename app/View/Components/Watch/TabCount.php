<?php

namespace App\View\Components\Watch;

use App\Models\WatchItem;
use App\View\Components\Concerns\Renderable;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/** The number beside a tab: a pile somebody has to look at. A slot, so an answer also shrinks it. */
class TabCount extends Component
{
    use Renderable;

    /** @param  'stale'|'outside'  $of */
    public function __construct(public readonly string $of) {}

    /** @return list<array{id: string, content: string}> */
    public static function slots(): array
    {
        return array_map(fn (string $of): array => (new static($of))->toSlot("watch-tab-{$of}"), ['stale', 'outside']);
    }

    public function render(): View
    {
        return view('components.watch.tab-count', [
            'domId' => "watch-tab-{$this->of}",
            'count' => $this->of === 'stale' ? WatchItem::query()->watched()->stale()->count() : WatchItem::query()->outside()->count(),
        ]);
    }
}
