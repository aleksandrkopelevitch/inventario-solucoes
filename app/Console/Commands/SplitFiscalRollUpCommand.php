<?php

namespace App\Console\Commands;

use App\Actions\SplitFiscal\RollUpSplitFiscalExecutions;
use App\Enums\DigibeeBoard;
use Illuminate\Console\Command;

/**
 * `digibee-board:rollup {board?}` — counts again, from the stored executions,
 * the five-minute buckets a board's cards and chart read (see
 * RollUpSplitFiscalExecutions). The sync does it for every window it reads;
 * this is for when the tables are created, and safe to run any time. Without
 * a board, every board.
 */
class SplitFiscalRollUpCommand extends Command
{
    protected $signature = 'digibee-board:rollup {board? : split-fiscal, svl-erp or vtex; every board when left out}';

    protected $description = 'Recount a monitoring board\'s five-minute rollup from its stored executions';

    public function handle(RollUpSplitFiscalExecutions $rollUp): int
    {
        $argument = $this->argument('board');
        $board = $argument === null ? null : DigibeeBoard::tryFrom((string) $argument);

        if ($argument !== null && $board === null) {
            $this->error('Unknown board. Use one of: ' . implode(', ', array_column(DigibeeBoard::cases(), 'value')) . '.');

            return self::INVALID;
        }

        foreach ($board !== null ? [$board] : DigibeeBoard::cases() as $each) {
            $rollUp->rebuild($each);
            $this->info("{$each->value}: rollup recounted.");
        }

        return self::SUCCESS;
    }
}
