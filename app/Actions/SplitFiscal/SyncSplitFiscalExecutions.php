<?php

namespace App\Actions\SplitFiscal;

use App\Enums\DigibeeBoard;
use App\Exceptions\DigibeeApiException;
use App\Models\SplitFiscalExecution;
use App\Models\SplitFiscalSync;
use App\Models\User;
use App\Support\Digibee\Monitor\DigibeeMonitorClient;
use App\Support\Digibee\Monitor\ExecutionCollector;
use App\Support\Digibee\Monitor\MonitorTime;
use App\Support\Digibee\Monitor\ServerSession;
use App\Support\SplitFiscal\ExecutionReading;
use App\Support\SplitFiscal\SplitFiscalFlows;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;

/**
 * Copies one board's pipelines' executions from Digibee into
 * `split_fiscal_executions`, for the dashboard to read — the work behind both
 * the five-minute schedule and the "Atualizar agora" button.
 *
 * One run asks the Executions route once per pipeline over the window since
 * the board's last SUCCESSFUL run, minus an overlap, so an execution recorded
 * late still lands; the upsert on the execution key makes the overlap free. A
 * failed run moves nothing: the next one asks the same window again.
 *
 * Pages come OLDEST first, up to the board's `max_pages` a pipeline. A
 * pipeline that has more stops at the last execution it read, and the run's
 * `window_to` becomes the earliest such instant (`truncated`): the next run
 * starts there, so a backlog is caught up, never skipped. Until 2026-12-17
 * pages came newest first and stopped at 20 (`ExecutionCollector::paged()`
 * clamped every `max_pages`): VTEX's stock and price lost two minutes in every
 * five, silently.
 *
 * After the executions, the buckets the window touched are counted again
 * (`RollUpSplitFiscalExecutions`) — what the board's cards and chart read.
 *
 * The schedule and the button share one lock per board (`{board}:sync`), so a
 * click during a scheduled run does not start a second read of the same window.
 */
class SyncSplitFiscalExecutions
{
    /** Seconds the lock outlives a run that died without releasing it — a VTEX run reads ~190 pages. */
    private const LOCK_SECONDS = 600;

    public function __construct(
        private readonly ExecutionReading $reading,
        private readonly RollUpSplitFiscalExecutions $rollUp,
    ) {}

    /**
     * @return SplitFiscalSync|null the run's record, or null when another run held the lock
     */
    public function handle(DigibeeBoard $board, string $trigger, ?User $user = null): ?SplitFiscalSync
    {
        $lock = Cache::lock($board->value . ':sync', self::LOCK_SECONDS);

        if (! $lock->get()) {
            return null;
        }

        try {
            return $this->run($board, $trigger, $user);
        } finally {
            $lock->release();
        }
    }

    private function run(DigibeeBoard $board, string $trigger, ?User $user): SplitFiscalSync
    {
        $to = CarbonImmutable::now();
        $last = SplitFiscalSync::lastSucceeded($board);
        $from = $last !== null
            ? CarbonImmutable::instance($last->window_to)->subMinutes((int) $board->config('overlap_minutes'))
            : $to->subHours((int) $board->config('first_lookback_hours'));

        // Never further back than what is kept: a server that stayed without a
        // session for two weeks has nothing older than ten days to recover.
        $from = $from->max($to->subDays((int) $board->config('retention_days')));

        $sync = new SplitFiscalSync([
            'board'       => $board,
            'trigger'     => $trigger,
            'window_from' => $from,
            'window_to'   => $to,
            'started_at'  => $to,
        ]);
        $sync->user()->associate($user);
        $sync->save();

        $session = (new ServerSession)->session();

        if ($session === null) {
            return $this->finish($sync, error: 'Sessão da Digibee expirada — um administrador precisa renová-la em "Sessão Digibee".');
        }

        $client = new DigibeeMonitorClient($session);
        $environment = (string) $board->config('environment');
        $maxPages = max(1, (int) $board->config('max_pages'));
        $fetched = 0;
        // Where the earliest pipeline that still had pages stopped.
        $reached = null;

        try {
            foreach (SplitFiscalFlows::pipelines($board) as $pipeline) {
                $cursor = null;
                $last = null;

                for ($page = 0; $page < $maxPages; $page++) {
                    $data = $client->executions($environment, $from, $to, DigibeeMonitorClient::MAX_PAGE, $pipeline, null, $cursor, 'ascending');
                    $records = array_values(array_filter((array) ($data['data'] ?? []), 'is_array'));

                    // Stored page by page: a run's pages of payloads would not
                    // fit in memory together.
                    $fetched += $this->store($board, $records, $pipeline);
                    $last = $this->lastInstant($records) ?? $last;

                    $cursor = $data['pagination']['nextCursor'] ?? null;
                    $hasNext = ($data['pagination']['hasNext'] ?? false) === true && is_string($cursor) && $cursor !== '';

                    if (! $hasNext) {
                        continue 2;
                    }
                }

                // Out of pages with more to read: this pipeline is complete up
                // to its last execution read (or not at all past `from`).
                $stopped = $last ?? $from;
                $reached = $reached === null ? $stopped : $reached->min($stopped);
            }
        } catch (DigibeeApiException|ConnectionException $e) {
            report($e);

            return $this->finish($sync, fetched: $fetched, error: 'A Digibee não respondeu à leitura: ' . mb_substr($e->getMessage(), 0, 300));
        }

        $this->rollUp->handle($board, $from, $to);

        if ($reached !== null) {
            $sync->window_to = $reached;
        }

        return $this->finish($sync, fetched: $fetched, truncated: $reached !== null);
    }

    /**
     * The newest timestamp on a page (pages come oldest first, but nothing
     * here depends on it).
     *
     * @param  list<array<string, mixed>>  $records
     */
    private function lastInstant(array $records): ?CarbonImmutable
    {
        $last = null;

        foreach ($records as $record) {
            if (MonitorTime::iso($record['timestamp'] ?? null) === null) {
                continue;
            }

            $at = CarbonImmutable::parse((string) $record['timestamp'])->utc();
            $last = $last === null ? $at : $last->max($at);
        }

        return $last;
    }

    /**
     * @param  list<array<string, mixed>>  $records
     */
    private function store(DigibeeBoard $board, array $records, string $pipeline): int
    {
        $rows = [];
        $now = now();

        foreach ($records as $record) {
            $attributes = (array) ($record['attributes'] ?? []);
            $key = $attributes['pipeline.key'] ?? null;
            $at = MonitorTime::iso($record['timestamp'] ?? null);

            if (! is_string($key) || $key === '' || $at === null) {
                continue;
            }

            $elapsed = $attributes['execution.elapsed_time_ms'] ?? null;

            $rows[$key] = [
                'execution_key'    => mb_substr($key, 0, 64),
                'pipeline'         => is_string($attributes['pipeline.name'] ?? null) ? $attributes['pipeline.name'] : $pipeline,
                'pipeline_version' => is_scalar($attributes['pipeline.version'] ?? null) ? mb_substr((string) $attributes['pipeline.version'], 0, 32) : null,
                'executed_at'      => CarbonImmutable::parse((string) $record['timestamp'])->utc(),
                'elapsed_ms'       => is_numeric($elapsed) && $elapsed >= 0 ? (int) $elapsed : null,
            ] + $this->reading->derive(
                $board,
                $pipeline,
                $attributes['payload.request'] ?? null,
                $attributes['payload.response'] ?? null,
                ExecutionCollector::statusCode($attributes),
            ) + [
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk(array_values($rows), 100) as $chunk) {
            SplitFiscalExecution::query()->upsert(
                $chunk,
                ['execution_key'],
                ['pipeline', 'pipeline_version', 'executed_at', 'status_code', 'outcome', 'destination', 'elapsed_ms', 'reference', 'detail', 'request', 'response', 'updated_at'],
            );
        }

        return count($rows);
    }

    private function finish(SplitFiscalSync $sync, int $fetched = 0, bool $truncated = false, ?string $error = null): SplitFiscalSync
    {
        $sync->forceFill([
            'fetched'     => $fetched,
            'truncated'   => $truncated,
            'error'       => $error,
            'finished_at' => now(),
        ])->save();

        return $sync;
    }
}
