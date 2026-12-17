<?php

namespace App\View\Components\SplitFiscal;

use App\Services\SplitFiscal\SplitFiscalBoard;
use App\Support\SplitFiscal\SplitFiscalUrls;
use App\View\Components\Concerns\Renderable;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * "Últimas execuções": the Split Fiscal feed, newest first, filtered by the
 * form above it, each row opening its stored request and response. Swapped
 * together with `Board` by the refresh and the poll.
 */
class Feed extends Component
{
    use Renderable;

    public const DOM_ID = 'split-fiscal-feed';

    public function __construct(
        public readonly SplitFiscalBoard $board,
        public readonly SplitFiscalUrls $urls,
    ) {}

    public static function slot(SplitFiscalBoard $board, SplitFiscalUrls $urls): array
    {
        return (new static($board, $urls))->toSlot(self::DOM_ID);
    }

    public function render(): View
    {
        return view('components.split-fiscal.feed', [
            'domId'      => self::DOM_ID,
            'executions' => $this->board->feed($this->urls->page()),
            'filtered'   => $this->board->filters() !== [],
            'note'       => $this->board->detailNote(),
        ]);
    }
}
