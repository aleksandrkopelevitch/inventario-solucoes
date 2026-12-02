<?php

namespace App\Actions\SplitFiscal;

use App\Exceptions\DigibeeApiException;
use App\Models\SplitFiscalExecution;
use App\Models\SplitFiscalSync;
use App\Models\User;
use App\Support\Digibee\Monitor\DigibeeMonitorClient;
use App\Support\Digibee\Monitor\ExecutionCollector;
use App\Support\Digibee\Monitor\LogRedactor;
use App\Support\Digibee\Monitor\MonitorTime;
use App\Support\Digibee\Monitor\ServerSession;
use App\Support\SplitFiscal\ExecutionOutcome;
use App\Support\SplitFiscal\SplitFiscalFlows;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;

/**
 * Copies the Split Fiscal pipelines' executions from Digibee into
 * `split_fiscal_executions`, for the dashboard to read — the work behind both
 * the five-minute schedule and the "Atualizar agora" button.
 *
 * One run asks the Executions route once per pipeline (pages of 100, up to
 * `split_fiscal.max_pages`) over the window since the last SUCCESSFUL run,
 * minus an overlap, so an execution recorded late still lands; the upsert on
 * the execution key makes the overlap free. A failed run moves nothing: the
 * next one asks the same window again.
 *
 * The schedule and the button share one lock, so a click during a scheduled
 * run does not start a second read of the same window.
 */
class SyncSplitFiscalExecutions
{
    private const LOCK = 'split-fiscal:sync';

    /** Seconds the lock outlives a run that died without releasing it. */
    private const LOCK_SECONDS = 300;

    public function __construct(private readonly LogRedactor $redactor) {}

    /**
     * @return SplitFiscalSync|null the run's record, or null when another run held the lock
     */
    public function handle(string $trigger, ?User $user = null): ?SplitFiscalSync
    {
        $lock = Cache::lock(self::LOCK, self::LOCK_SECONDS);

        if (! $lock->get()) {
            return null;
        }

        try {
            return $this->run($trigger, $user);
        } finally {
            $lock->release();
        }
    }

    private function run(string $trigger, ?User $user): SplitFiscalSync
    {
        $to = CarbonImmutable::now();
        $last = SplitFiscalSync::lastSucceeded();
        $from = $last !== null
            ? CarbonImmutable::instance($last->window_to)->subMinutes((int) config('split_fiscal.overlap_minutes'))
            : $to->subHours((int) config('split_fiscal.first_lookback_hours'));

        // Never further back than what is kept: a server that stayed without a
        // session for two weeks has nothing older than ten days to recover.
        $from = $from->max($to->subDays((int) config('split_fiscal.retention_days')));

        $sync = new SplitFiscalSync([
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
        $environment = (string) config('split_fiscal.environment');
        $fetched = 0;
        $truncated = false;

        try {
            foreach (SplitFiscalFlows::pipelines() as $pipeline) {
                [$records, , $hasNext] = ExecutionCollector::paged(
                    fn (?string $cursor) => $client->executions($environment, $from, $to, DigibeeMonitorClient::MAX_PAGE, $pipeline, null, $cursor),
                    (int) config('split_fiscal.max_pages'),
                );

                $fetched += $this->store($records, $pipeline);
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
    private function store(array $records, string $pipeline): int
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

            $step = SplitFiscalFlows::step($pipeline);
            $kind = $step['kind'] ?? 'ida';
            $request = $this->open($attributes['payload.request'] ?? null);
            $response = $this->open($attributes['payload.response'] ?? null);
            $code = ExecutionCollector::statusCode($attributes);
            $elapsed = $attributes['execution.elapsed_time_ms'] ?? null;
            $outcome = ExecutionOutcome::outcome($code, $response, $request, $kind);

            $rows[$key] = [
                'execution_key'    => mb_substr($key, 0, 64),
                'pipeline'         => is_string($attributes['pipeline.name'] ?? null) ? $attributes['pipeline.name'] : $pipeline,
                'pipeline_version' => is_scalar($attributes['pipeline.version'] ?? null) ? mb_substr((string) $attributes['pipeline.version'], 0, 32) : null,
                'executed_at'      => CarbonImmutable::parse((string) $record['timestamp'])->utc(),
                'status_code'      => $code !== null && $code >= 0 && $code < 65536 ? $code : null,
                'outcome'          => $outcome->value,
                'elapsed_ms'       => is_numeric($elapsed) && $elapsed >= 0 ? (int) $elapsed : null,
                'reference'        => ExecutionOutcome::reference($request, $response, $step['reference'] ?? []),
                'detail'           => ExecutionOutcome::detail($outcome, $response, $request, $kind),
                'request'          => $this->storedText($request),
                'response'         => $this->storedText($response),
                'created_at'       => $now,
                'updated_at'       => $now,
            ];
        }

        foreach (array_chunk(array_values($rows), 100) as $chunk) {
            SplitFiscalExecution::query()->upsert(
                $chunk,
                ['execution_key'],
                ['pipeline', 'pipeline_version', 'executed_at', 'status_code', 'outcome', 'elapsed_ms', 'reference', 'detail', 'request', 'response', 'updated_at'],
            );
        }

        return count($rows);
    }

    /**
     * A payload, opened (JSON in a string decoded, at every level), stripped of
     * what is never stored (`split_fiscal.omit_payload_keys`) and REDACTED —
     * before anything reads it, so the outcome, the detail and the reference
     * are derived from exactly what the database will hold. `LogRedactor::
     * json()` redacts each string at its own level, then the whole.
     */
    private function open(mixed $payload): mixed
    {
        if ($payload === null || $payload === '') {
            return null;
        }

        $data = ExecutionOutcome::omit(ExecutionOutcome::open($payload), (array) config('split_fiscal.omit_payload_keys'));

        if (! is_array($data)) {
            return $this->redactor->redact(is_string($data) ? $data : (string) json_encode($data));
        }

        $json = $this->redactor->json($data, 0);
        $redacted = json_decode($json, true);

        // A mask that broke the JSON keeps the redacted text rather than nothing.
        return is_array($redacted) ? $redacted : $json;
    }

    /** What the database holds: the opened, redacted payload as JSON (or text). */
    private function storedText(mixed $payload): ?string
    {
        return match (true) {
            $payload === null   => null,
            is_string($payload) => $payload,
            default             => (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        };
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
