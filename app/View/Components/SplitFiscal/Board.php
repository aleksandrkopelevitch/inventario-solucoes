<?php

namespace App\View\Components\SplitFiscal;

use App\Actions\SplitFiscal\RefreshSplitFiscalBoard;
use App\Services\SplitFiscal\SplitFiscalBoard;
use App\Support\SplitFiscal\SplitFiscalUrls;
use App\View\Components\Concerns\Renderable;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * The top of the Split Fiscal dashboard: freshness and "Atualizar agora", the
 * three systems, a card per process with its steps drawn as lanes, and the
 * activity chart. An updatable slot — the refresh and the poll swap it — and
 * it carries the poll's marker, keyed by the newest read it shows, so a newer
 * read starts a new loop and the old one stops.
 *
 * The feed below it is a slot of its own (`Feed`): the filter form sits
 * between the two, outside both, so a swap never drops what is being typed.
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
        $version = SplitFiscalBoard::version();

        return view('components.split-fiscal.board', [
            'domId'         => self::DOM_ID,
            'processes'     => $this->board->processes(),
            'systems'       => $this->board->systems(),
            'totals'        => $this->board->totals(),
            'activity'      => $this->board->activity(),
            'lastSync'      => $this->board->lastSync(),
            'lastSucceeded' => $this->board->lastSucceeded(),
            'cooldownUntil' => RefreshSplitFiscalBoard::cooldownUntil(),
            'pollUrl'       => $this->urls->board(['v' => $version] + $this->board->filters()),
            'periodLabel'   => SplitFiscalBoard::PERIODS[$this->board->period][0],
            'periodPhrase'  => SplitFiscalBoard::PERIODS[$this->board->period][3],
        ]);
    }
}
