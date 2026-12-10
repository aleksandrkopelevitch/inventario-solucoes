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
 * One run asks the Executions route once per pipeline (pages of 100, up to
 * the board's `max_pages`) over the window since the board's last SUCCESSFUL run,
 * minus an overlap, so an execution recorded late still lands; the upsert on
 * the execution key makes the overlap free. A failed run moves nothing: the
 * next one asks the same window again.
 *
 * The schedule and the button share one lock per board (`{board}:sync`), so a
 * click during a scheduled run does not start a second read of the same window.
 */
class SyncSplitFiscalExecutions
{
    /** Seconds the lock outlives a run that died without releasing it. */
    private const LOCK_SECONDS = 300;

    public function __construct(private readonly ExecutionReading $reading) {}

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
        $fetched = 0;
        $truncated = false;

        try {
            foreach (SplitFiscalFlows::pipelines($board) as $pipeline) {
                [$records, , $hasNext] = ExecutionCollector::paged(
                    fn (?string $cursor) => $client->executions($environment, $from, $to, DigibeeMonitorClient::MAX_PAGE, $pipeline, null, $cursor),
                    (int) $board->config('max_pages'),
                );

                $fetched += $this->store($board, $records, $pipeline);
                $truncated = $truncated || $hasNext;
            }
        } catch (DigibeeApiException|ConnectionException $e) {
            report($e);

            return $this->finish($sync, fetched: $fetched, error: 'A Digibee não respondeu à leitura: ' . mb_substr($e->getMessage(), 0, 300));
        }

        return $this->finish($sync, fetched: $fetched, truncated: $truncated);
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
