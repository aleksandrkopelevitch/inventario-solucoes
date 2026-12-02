<?php

namespace App\Console\Commands;

use App\Actions\SplitFiscal\RederiveSplitFiscalExecutions;
use Illuminate\Console\Command;

/**
 * `split-fiscal:rederive` — applies the current reading rules to every
 * Split Fiscal execution already stored (see RederiveSplitFiscalExecutions).
 * Run once by a migration when the rules change; safe to run any time.
 */
class SplitFiscalRederiveCommand extends Command
{
    protected $signature = 'split-fiscal:rederive';

    protected $description = 'Re-derive outcome, message, reference and stored payloads of every Split Fiscal execution with the current rules';

    public function handle(RederiveSplitFiscalExecutions $rederive): int
    {
        $this->info($rederive->handle() . ' execution(s) updated.');

        return self::SUCCESS;
    }
}
