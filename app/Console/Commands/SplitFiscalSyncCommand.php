<?php

namespace App\Console\Commands;

use App\Actions\SplitFiscal\SyncSplitFiscalExecutions;
use App\Enums\DigibeeBoard;
use App\Models\SplitFiscalSync;
use Illuminate\Console\Command;

/**
 * `digibee-board:sync {board}` — copies one "Monitoramento Digibee" board's
 * pipelines' executions from Digibee for its dashboard (`/split-fiscal`,
 * `/svl-erp`). Scheduled every five minutes per board (routes/console.php);
 * the dashboard's "Atualizar agora" runs the same action.
 *
 * `split-fiscal:sync`, its name before there was a second board, still works
 * and means the Split Fiscal board.
 *
 * It reads with the server's Digibee session ("Sessão Digibee"), so it runs on
 * the server — unlike `digibee:logs`, which reads with a workstation session.
 */
class SplitFiscalSyncCommand extends Command
{
    protected $signature = 'digibee-board:sync {board=split-fiscal : split-fiscal, svl-erp or vtex}';

    protected $aliases = ['split-fiscal:sync'];

    protected $description = 'Copy a monitoring board\'s pipelines\' executions from Digibee for its dashboard';

    public function handle(SyncSplitFiscalExecutions $sync): int
    {
        $board = DigibeeBoard::tryFrom((string) $this->argument('board'));

        if ($board === null) {
            $this->error('Unknown board. Use one of: ' . implode(', ', array_column(DigibeeBoard::cases(), 'value')) . '.');

            return self::INVALID;
        }

        $run = $sync->handle($board, SplitFiscalSync::TRIGGER_SCHEDULE);

        if ($run === null) {
            $this->info('Another read is in progress — nothing to do.');

            return self::SUCCESS;
        }

        if ($run->error !== null) {
            $this->error($run->error);

            return self::FAILURE;
        }

        $this->info("{$run->fetched} execution(s) read" . ($run->truncated ? ' (a pipeline had more pages than the ceiling)' : '') . '.');

        return self::SUCCESS;
    }
}
