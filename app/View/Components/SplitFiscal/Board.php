<?php

namespace App\View\Components\SplitFiscal;

use App\Actions\SplitFiscal\RefreshSplitFiscalBoard;
use App\Services\SplitFiscal\SplitFiscalBoard;
use App\Support\SplitFiscal\SplitFiscalUrls;
use App\View\Components\Concerns\Renderable;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * The top of a monitoring board (Split Fiscal, SVL ⇄ ERP): freshness and "Atualizar agora", the
 * three systems with the animated lanes between them, and the period in four
 * numbers. An updatable slot — the refresh and the poll swap it — and it
 * carries the poll's marker, keyed by the newest read it shows, so a newer
 * read starts a new loop and the old one stops.
 *
 * Below it, in this order: the filter form (outside every slot, so a swap
 * never drops what is being typed), the feed (`Feed`), then the process cards
 * and the activity chart (`Processes`). The three slots swap together.
 */
class Board extends Component
{
    use Renderable;

    public const DOM_ID = 'split-fiscal-board';

    /** The poll: once a minute, for up to twelve hours on an open tab. */
    public const POLL_INTERVAL_MS = 60_000;

    public const POLL_MAX = 720;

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
        $version = SplitFiscalBoard::version($this->board->digibeeBoard);

        return view('components.split-fiscal.board', [
            'domId'         => self::DOM_ID,
            'systems'       => $this->board->systems(),
            'totals'        => $this->board->totals(),
            'lastSync'      => $this->board->lastSync(),
            'lastSucceeded' => $this->board->lastSucceeded(),
            'cooldownUntil' => RefreshSplitFiscalBoard::cooldownUntil($this->board->digibeeBoard),
            'pollUrl'       => $this->urls->board(['v' => $version] + $this->board->filters()),
            'periodLabel'   => SplitFiscalBoard::PERIODS[$this->board->period][0],
        ]);
    }
}
