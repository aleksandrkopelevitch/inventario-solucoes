<?php

namespace App\Actions\SplitFiscal;

use App\Enums\DigibeeBoard;
use App\Enums\SplitFiscalOutcome;
use App\Models\SplitFiscalErrorRollup;
use App\Models\SplitFiscalExecution;
use App\Models\SplitFiscalRollup;
use App\Support\SplitFiscal\ExecutionOutcome;
use App\Support\SplitFiscal\SplitFiscalFlows;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Counts a board's executions into five-minute buckets (`split_fiscal_rollups`,
 * `split_fiscal_error_rollups`), which the board's cards and chart read
 * instead of the executions: VTEX's stock and price are ~3.9 million a day,
 * and they keep their single executions for 24 hours only.
 *
 * The buckets a window touches are DELETED and counted again from the
 * executions, never incremented: the sync's overlap, an execution recorded
 * late and a window read twice all land in the same bucket, and only a
 * recount says how many distinct executions it holds.
 *
 * Never below the oldest execution still stored for that pipeline: a bucket
 * whose executions were pruned (`detail_retention_hours`, VTEX's stock and
 * price after 24 hours) would be recounted as empty, and its count is all
 * that is left of it.
 */
class RollUpSplitFiscalExecutions
{
    private const INSERT_CHUNK = 500;

    /** Recount the buckets from the one holding `$from` to the one holding `$to`. */
    public function handle(DigibeeBoard $board, CarbonImmutable $from, CarbonImmutable $to): void
    {
        $seconds = SplitFiscalRollup::BUCKET_SECONDS;
        $first = intdiv($from->getTimestamp(), $seconds) * $seconds;
        $last = intdiv($to->getTimestamp(), $seconds) * $seconds;

        foreach (SplitFiscalFlows::pipelines($board) as $pipeline) {
            // From the bucket of the oldest execution still stored — read
            // from what is stored, not from the retention, so the first count
            // (the migration) takes every day there is. That bucket is skipped
            // only when it reaches back past the pipeline's retention: the
            // prune may have taken part of it.
            $oldest = SplitFiscalExecution::query()->where('pipeline', $pipeline)->min('executed_at');

            if ($oldest === null) {
                continue;
            }

            $held = CarbonImmutable::parse($oldest, 'UTC')->getTimestamp();
            $start = intdiv($held, $seconds) * $seconds;
            $cutoff = CarbonImmutable::now()->subHours($board->detailRetentionHours($pipeline))->getTimestamp();

            if ($start < $cutoff && $start < $held) {
                $start += $seconds;
            }

            $lower = max($first, $start);

            if ($lower <= $last) {
                $this->recount($pipeline, $lower, $last + $seconds);
            }
        }
    }

    /** Everything the board still holds, counted again — after a rederive, and once when the tables were created. */
    public function rebuild(DigibeeBoard $board): void
    {
        $now = CarbonImmutable::now();

        $this->handle($board, $now->subDays((int) $board->config('retention_days')), $now);
    }

    /** One pipeline's buckets in [`$start`, `$end`), epoch seconds on bucket marks. */
    private function recount(string $pipeline, int $start, int $end): void
    {
        $from = CarbonImmutable::createFromTimestampUTC($start);
        $until = CarbonImmutable::createFromTimestampUTC($end);

        $executions = fn () => SplitFiscalExecution::query()->toBase()
            ->where('pipeline', $pipeline)
            ->where('executed_at', '>=', $from)
            ->where('executed_at', '<', $until);

        $connection = SplitFiscalExecution::query()->getConnection();
        $seconds = SplitFiscalRollup::BUCKET_SECONDS;
        // The bucket's number since the epoch; its start is that times the size.
        $bucket = SplitFiscalRollup::bucketIndex($connection->getDriverName(), 'executed_at', 0, $seconds);

        // The covering index (pipeline, executed_at, outcome, elapsed_ms,
        // destination) answers this without the payloads.
        $counts = $executions()
            ->selectRaw("{$bucket} as bucket, outcome, destination, count(*) as executions, coalesce(sum(elapsed_ms), 0) as elapsed_sum, count(elapsed_ms) as elapsed_count")
            ->groupByRaw("{$bucket}, outcome, destination")
            ->get()
            ->map(fn (object $row) => [
                'pipeline'      => $pipeline,
                'bucket_at'     => CarbonImmutable::createFromTimestampUTC((int) $row->bucket * $seconds),
                'outcome'       => (string) $row->outcome,
                'destination'   => $row->destination,
                'executions'    => (int) $row->executions,
                'elapsed_sum'   => (int) $row->elapsed_sum,
                'elapsed_count' => (int) $row->elapsed_count,
            ])
            ->all();

        // Errors by message, folded into their family here: "Error processing
        // incoming invoice <key>." is one error, not one per note.
        $families = [];

        $errors = $executions()
            ->where('outcome', SplitFiscalOutcome::Error->value)
            ->whereNotNull('detail')
            ->selectRaw("{$bucket} as bucket, detail, count(*) as executions")
            ->groupByRaw("{$bucket}, detail")
            ->get();

        foreach ($errors as $row) {
            $key = (int) $row->bucket * $seconds . '|' . ExecutionOutcome::family((string) $row->detail);
            $families[$key] = ($families[$key] ?? 0) + (int) $row->executions;
        }

        $errorRows = [];

        foreach ($families as $key => $count) {
            [$at, $family] = explode('|', $key, 2);

            $errorRows[] = [
                'pipeline'   => $pipeline,
                'bucket_at'  => CarbonImmutable::createFromTimestampUTC((int) $at),
                'family'     => mb_substr($family, 0, 255),
                'executions' => $count,
            ];
        }

        // One transaction per pipeline: a render never sees a bucket deleted
        // and not yet counted again.
        DB::transaction(function () use ($pipeline, $from, $until, $counts, $errorRows) {
            foreach ([SplitFiscalRollup::class, SplitFiscalErrorRollup::class] as $model) {
                $model::query()
                    ->where('pipeline', $pipeline)
                    ->where('bucket_at', '>=', $from)
                    ->where('bucket_at', '<', $until)
                    ->delete();
            }

            foreach (array_chunk($counts, self::INSERT_CHUNK) as $chunk) {
                SplitFiscalRollup::query()->insert($chunk);
            }

            foreach (array_chunk($errorRows, self::INSERT_CHUNK) as $chunk) {
                SplitFiscalErrorRollup::query()->insert($chunk);
            }
        });
    }
}
