<?php

namespace App\Console\Commands;

use App\Actions\SplitFiscal\RederiveSplitFiscalExecutions;
use App\Enums\DigibeeBoard;
use Illuminate\Console\Command;

/**
 * `digibee-board:rederive {board}` — applies the current reading rules to
 * every execution of one board already stored (see
 * RederiveSplitFiscalExecutions). Run by a migration when the rules change;
 * safe to run any time. `split-fiscal:rederive`, which the older migrations
 * call, still works and means the Split Fiscal board.
 */
class SplitFiscalRederiveCommand extends Command
{
    protected $signature = 'digibee-board:rederive {board=split-fiscal : split-fiscal, svl-erp or vtex}';

    protected $aliases = ['split-fiscal:rederive'];

    protected $description = 'Re-derive outcome, message, reference and stored payloads of a monitoring board\'s executions with the current rules';

    public function handle(RederiveSplitFiscalExecutions $rederive): int
    {
        $board = DigibeeBoard::tryFrom((string) $this->argument('board'));

        if ($board === null) {
            $this->error('Unknown board. Use one of: ' . implode(', ', array_column(DigibeeBoard::cases(), 'value')) . '.');

            return self::INVALID;
        }

        $this->info($rederive->handle($board) . ' execution(s) updated.');

        return self::SUCCESS;
    }
}
