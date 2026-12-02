<?php

namespace App\View\Components\SplitFiscal;

use App\Services\SplitFiscal\SplitFiscalBoard;
use App\View\Components\Concerns\Renderable;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * The Split Fiscal process cards — each step a lane between the logos, with
 * its numbers and the ERP's most frequent errors — and the activity chart.
 * Below the feed, by the user's call (2026-12-02): the executions are what
 * people come for, the cards explain them. Swapped with `Board` and `Feed`.
 */
class Processes extends Component
{
    use Renderable;

    public const DOM_ID = 'split-fiscal-processes';

    public function __construct(public readonly SplitFiscalBoard $board) {}

    public static function slot(SplitFiscalBoard $board): array
    {
        return (new static($board))->toSlot(self::DOM_ID);
    }

    public function render(): View
    {
        return view('components.split-fiscal.processes', [
            'domId'        => self::DOM_ID,
            'processes'    => $this->board->processes(),
            'totals'       => $this->board->totals(),
            'activity'     => $this->board->activity(),
            'periodLabel'  => SplitFiscalBoard::PERIODS[$this->board->period][0],
            'periodPhrase' => SplitFiscalBoard::PERIODS[$this->board->period][3],
        ]);
    }
}
