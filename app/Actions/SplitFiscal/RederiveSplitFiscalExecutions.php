<?php

namespace App\Actions\SplitFiscal;

use App\Enums\DigibeeBoard;
use App\Models\SplitFiscalExecution;
use App\Support\SplitFiscal\ExecutionReading;

/**
 * Applies the CURRENT reading rules (`ExecutionReading`) to every execution
 * already stored: outcome, status code, main message, reference, and what is
 * kept of the payloads (`xml` omitted, redacted).
 *
 * The sync re-reads only the last few minutes from Digibee, so without this a
 * rule that improves reaches new executions only. On 2026-12-02 the rows the
 * first version had stored still showed a bare "6218" and no message after the
 * fixed rules were deployed, and still held the NF-e XML they should never
 * have kept. It works from what is stored, not from Digibee: it needs no
 * session, and an execution past Digibee's own retention is still fixed.
 */
class RederiveSplitFiscalExecutions
{
    public function __construct(
        private readonly ExecutionReading $reading,
        private readonly RollUpSplitFiscalExecutions $rollUp,
    ) {}

    /** @return int how many of the board's rows changed */
    public function handle(DigibeeBoard $board): int
    {
        $changed = 0;

        SplitFiscalExecution::query()
            ->forBoard($board)
            // Every column, not a list: older migrations run this command
            // before later columns (`destination`) exist, and a column that a
            // derivation fills must be loaded for `isDirty()` to compare it.
            ->lazyById(200)
            ->each(function (SplitFiscalExecution $execution) use ($board, &$changed) {
                $derived = $this->reading->derive($board, $execution->pipeline, $execution->request, $execution->response, $execution->status_code);

                $execution->forceFill($derived);

                if ($execution->isDirty()) {
                    $execution->save();
                    $changed++;
                }
            });

        // A changed outcome or message moves counts between buckets' rows.
        // Only what the executions still hold is recounted; older buckets of
        // a pipeline kept less (`detail_retention_hours`) keep their counts.
        if ($changed > 0) {
            $this->rollUp->rebuild($board);
        }

        return $changed;
    }
}
