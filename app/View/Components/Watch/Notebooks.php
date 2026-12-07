<?php

namespace App\View\Components\Watch;

use App\Models\Notebook;
use App\Models\WatchItem;
use App\Models\WatchPageScan;
use App\View\Components\Concerns\Renderable;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/** Every caderno, whether iSol reads it, and how the last reading went. */
class Notebooks extends Component
{
    use Renderable;

    public const DOM_ID = 'watch-notebooks-slot';

    public static function slot(): array
    {
        return (new static)->toSlot(self::DOM_ID);
    }

    public function render(): View
    {
        $scans = WatchPageScan::query()
            ->join('documentation_pages', 'documentation_pages.id', '=', 'watch_page_scans.documentation_page_id')
            ->get(['documentation_pages.notebook_id', 'watch_page_scans.scanned_at', 'watch_page_scans.error'])
            ->groupBy('notebook_id');

        $open = WatchItem::query()->open()
            ->join('documentation_pages', 'documentation_pages.id', '=', 'watch_items.documentation_page_id')
            ->pluck('documentation_pages.notebook_id')
            ->countBy();

        return view('components.watch.notebooks', [
            'domId' => self::DOM_ID,
            'rows'  => Notebook::query()->withCount('pages')->orderByDesc('watch_enabled')->orderBy('name')->get()->map(fn (Notebook $notebook): array => [
                'notebook' => $notebook,
                'open'     => $open->get($notebook->id, 0),
                'read'     => $scans->get($notebook->id)?->max('scanned_at'),
                'failed'   => $scans->get($notebook->id)?->whereNotNull('error')->count() ?? 0,
            ]),
        ]);
    }
}
