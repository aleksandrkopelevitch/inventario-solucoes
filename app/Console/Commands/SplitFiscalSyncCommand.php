<?php

namespace App\Console\Commands;

use App\Actions\SplitFiscal\SyncSplitFiscalExecutions;
use App\Models\SplitFiscalSync;
use Illuminate\Console\Command;

/**
 * `split-fiscal:sync` — copies the Split Fiscal pipelines' executions from
 * Digibee for the dashboard (`/split-fiscal`). Scheduled every five minutes
 * (routes/console.php); the dashboard's "Atualizar agora" runs the same action.
 *
 * It reads with the server's Digibee session ("Sessão Digibee"), so it runs on
 * the server — unlike `digibee:logs`, which reads with a workstation session.
 */
class SplitFiscalSyncCommand extends Command
{
    protected $signature = 'split-fiscal:sync';

    protected $description = 'Copy the Split Fiscal pipelines\' executions from Digibee for the dashboard';

    public function handle(SyncSplitFiscalExecutions $sync): int
    {
        $run = $sync->handle(SplitFiscalSync::TRIGGER_SCHEDULE);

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
