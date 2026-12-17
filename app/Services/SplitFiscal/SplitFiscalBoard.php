<?php

namespace App\Services\SplitFiscal;

use App\Enums\DigibeeBoard;
use App\Enums\SplitFiscalOutcome;
use App\Models\SplitFiscalErrorRollup;
use App\Models\SplitFiscalExecution;
use App\Models\SplitFiscalRollup;
use App\Models\SplitFiscalSync;
use App\Support\SplitFiscal\SplitFiscalFlows;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator as BaseCursorPaginator;

/**
 * Everything one monitoring board shows (Split Fiscal, SVL ⇄ ERP —
 * `$digibeeBoard`), read from the local copy (`split_fiscal_executions`) —
 * never from Digibee. One instance answers one render: the period, process,
 * status and reference filters are fixed at construction, so the numbers and
 * the feed agree.
 */
class SplitFiscalBoard
{
    /** period key => [label, hours, bucket hours, as it reads inside a sentence] */
    public const PERIODS = [
        '24h' => ['Últimas 24 horas', 24, 1, 'nas últimas 24 horas'],
        '3d'  => ['Últimos 3 dias', 72, 3, 'nos últimos 3 dias'],
        '7d'  => ['Últimos 7 dias', 168, 6, 'nos últimos 7 dias'],
    ];

    public const STATUSES = [
        'all'     => 'Todos os status',
        'error'   => 'Só erros',
        'unknown' => 'Sem confirmação',
        'success' => 'Só sucessos',
    ];

    public const PER_PAGE = 25;

    public readonly CarbonImmutable $to;

    public readonly CarbonImmutable $from;

    public function __construct(
        public readonly DigibeeBoard $digibeeBoard,
        public readonly string $period = '24h',
        public readonly ?string $process = null,
        public readonly string $status = 'all',
        public readonly ?string $destination = null,
        public readonly ?string $reference = null,
    ) {
        $this->to = CarbonImmutable::now();

        // On a five-minute mark: the rollup's buckets start there, so the
        // counts and the feed cover the same executions.
        $seconds = SplitFiscalRollup::BUCKET_SECONDS;
        $this->from = CarbonImmutable::createFromTimestampUTC(intdiv($this->to->subHours(self::PERIODS[$period][1] ?? 24)->getTimestamp(), $seconds) * $seconds);
    }

    /** @return array<string, string> the filters as they go back into a URL, defaults left out */
    public function filters(): array
    {
        return array_filter([
            'period'      => $this->period !== '24h' ? $this->period : null,
            'process'     => $this->process,
            'status'      => $this->status !== 'all' ? $this->status : null,
            'destination' => $this->destination,
            'reference'   => $this->reference,
        ]);
    }

    /**
     * Each process with its steps' numbers over the period.
     *
     * @return list<array<string, mixed>>
     */
    public function processes(): array
    {
        $stats = $this->stepStats();

        return array_values(array_map(fn (array $process) => $process + [
            'stats' => array_map(fn (array $step) => $stats[$step['pipeline']], $process['steps']),
        ], SplitFiscalFlows::processes($this->digibeeBoard)));
    }

    /**
     * How many executions each system sent and received, and how many passed
     * through Digibee, over the period.
     *
     * A receiver the board routes (SVL ⇄ ERP's "ERP") also says how many of
     * those each real destination took (`by`: SAP, Viasoft).
     *
     * @return array<string, array{sent: int, received: int, total: int, errors: int, by: array<string, int>}>
     */
    public function systems(): array
    {
        $systems = array_fill_keys(SplitFiscalFlows::systemKeys($this->digibeeBoard), ['sent' => 0, 'received' => 0, 'total' => 0, 'errors' => 0, 'by' => []]);
        $stats = $this->stepStats();

        foreach (SplitFiscalFlows::processes($this->digibeeBoard) as $process) {
            foreach ($process['steps'] as $step) {
                $numbers = $stats[$step['pipeline']];

                // A system off the strip (`extra_systems`) has no block to count in.
                if (isset($systems[$step['from']])) {
                    $systems[$step['from']]['sent'] += $numbers['total'];
                }

                if (isset($systems[$step['to']])) {
                    $systems[$step['to']]['received'] += $numbers['total'];
                }

                foreach ($numbers['destinations'] as $destination => $count) {
                    $systems[$step['to']]['by'][$destination] = ($systems[$step['to']]['by'][$destination] ?? 0) + $count;
                }

                $systems['digibee']['total'] += $numbers['total'];
                $systems['digibee']['errors'] += $numbers['error'];
            }
        }

        return $systems;
    }

    /** @return array{total: int, success: int, error: int, unknown: int, rate: ?int} */
    public function totals(): array
    {
        $totals = ['total' => 0, 'success' => 0, 'error' => 0, 'unknown' => 0];

        foreach ($this->stepStats() as $numbers) {
            foreach (array_keys($totals) as $key) {
                $totals[$key] += $numbers[$key];
            }
        }

        $settled = $totals['success'] + $totals['error'];

        return $totals + ['rate' => $settled > 0 ? (int) floor($totals['success'] * 100 / $settled) : null];
    }

    /**
     * Executions per bucket across the period, by outcome — the "Atividade"
     * chart. Summed from the five-minute rollup (`split_fiscal_rollups`), one
     * row per bucket and outcome: VTEX's stock and price are ~3.9 million
     * executions a day, and their single executions are kept 24 hours only.
     *
     * @return array{buckets: list<array{at: CarbonImmutable, success: int, error: int, unknown: int, total: int}>, max: int, hours: int}
     */
    public function activity(): array
    {
        $hours = self::PERIODS[$this->period][2] ?? 1;
        $tz = (string) config('app.display_timezone');
        $start = $this->from->setTimezone($tz)->startOfHour();
        $start = $start->setTime($start->hour - ($start->hour % $hours), 0);

        $buckets = [];

        for ($at = $start; $at < $this->to; $at = $at->addHours($hours)) {
            $buckets[] = ['at' => $at, 'success' => 0, 'error' => 0, 'unknown' => 0, 'total' => 0];
        }

        $query = $this->scopedRollups(SplitFiscalRollup::query())->toBase();
        // The display timezone only places the first bucket; the rest is
        // whole bucket lengths on the epoch.
        $bucket = SplitFiscalRollup::bucketIndex($query->getConnection()->getDriverName(), 'bucket_at', $start->getTimestamp(), $hours * 3600);

        $rows = $query
            ->selectRaw("{$bucket} as bucket, outcome, sum(executions) as total")
            ->groupByRaw("{$bucket}, outcome")
            ->get();

        foreach ($rows as $row) {
            $index = (int) $row->bucket;

            if (! isset($buckets[$index])) {
                continue;
            }

            $buckets[$index][$row->outcome] = ($buckets[$index][$row->outcome] ?? 0) + (int) $row->total;
            $buckets[$index]['total'] += (int) $row->total;
        }

        return ['buckets' => $buckets, 'max' => max(1, ...array_column($buckets, 'total')), 'hours' => $hours];
    }

    /** `scoped()` for the rollup: the period, the process and the destination. */
    private function scopedRollups(Builder $query): Builder
    {
        $query->where('bucket_at', '>=', $this->from)->where('bucket_at', '<=', $this->to);

        if ($this->destination !== null) {
            $query->where('destination', $this->destination);
        }

        return $query->whereIn('pipeline', $this->process !== null
            ? SplitFiscalFlows::pipelinesOf($this->digibeeBoard, $this->process)
            : SplitFiscalFlows::pipelines($this->digibeeBoard));
    }

    /**
     * The feed, newest first, filters applied, without the payloads. Paged by
     * cursor (`executed_at`, `id`): an OFFSET grows with the page, and a row
     * the sync inserts meanwhile would push the next page's first row back
     * onto it.
     */
    public function feed(string $path): CursorPaginator
    {
        return self::paged($this->executions(), self::PER_PAGE)
            ->withPath($path)
            ->appends($this->filters())
            ->fragment('ultimas-execucoes');
    }

    /**
     * One page of a query ordered like `executions()` (the feed, a board's
     * table), by cursor. Laravel writes the cursor as `executed_at < ? or
     * (executed_at = ? and id < ?)`, an OR no index can start from, so Postgres
     * walked every newer row to reach a deep page (~270 ms on SVL's seven
     * days). The same bound alone, inclusive, is redundant for the result and
     * is where the index scan starts.
     *
     * A cursor that is not one this method wrote is ignored and the first page
     * shown, as `?page=abc` used to be: Laravel accepts any base64 JSON, and a
     * cursor without `id` threw, a non-date failed the query on Postgres — a
     * 500 anyone could cause, on the magic link too (2026-12-16).
     */
    public static function paged(Builder $query, int $perPage): CursorPaginator
    {
        $cursor = self::validCursor(BaseCursorPaginator::resolveCurrentCursor());

        if ($cursor === null) {
            // Not null: cursorPaginate() would read the request's cursor again.
            // An empty string decodes to no cursor at all, the first page.
            return $query->cursorPaginate($perPage, cursor: '');
        }

        $query->where('executed_at', $cursor->pointsToNextItems() ? '<=' : '>=', $cursor->parameter('executed_at'));

        return $query->cursorPaginate($perPage, cursor: $cursor);
    }

    /** The cursor when it holds exactly what `executions()`' order writes, else null. */
    private static function validCursor(?Cursor $cursor): ?Cursor
    {
        if ($cursor === null) {
            return null;
        }

        $parameters = $cursor->toArray();
        $at = $parameters['executed_at'] ?? null;
        $id = $parameters['id'] ?? null;

        $valid = count($parameters) === 3
            && is_bool($parameters['_pointsToNextItems'])
            && is_int($id) && $id > 0
            && is_string($at)
            && self::isTimestamp($at);

        return $valid ? $cursor : null;
    }

    /**
     * A real `Y-m-d H:i:s` the database will read: it survives a round trip
     * (PHP rolls 30/02 over into March, Postgres refuses it) and has a year
     * Postgres has (there is no year 0).
     */
    private static function isTimestamp(string $value): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);

        return $parsed !== false && $parsed->format('Y-m-d H:i:s') === $value && $value >= '1970-01-01 00:00:00';
    }

    /**
     * The feed's query, every filter applied, newest first, without the
     * payloads — the screen pages it, the MCP (`get_digibee_board`) takes a
     * slice, so both list exactly the same executions.
     */
    public function executions(): Builder
    {
        $query = $this->scoped(SplitFiscalExecution::query()->withoutPayloads());

        if ($this->status !== 'all') {
            $query->where('outcome', $this->status);
        }

        // One box for "NF 5600", "pedido 10" and "já está pago": the reference
        // and the ERP's message.
        if ($this->reference !== null) {
            $query->where(fn (Builder $q) => $q->whereFolded('reference', $this->reference)->orWhereFolded('detail', $this->reference));
        }

        return $query->orderByDesc('executed_at')->orderByDesc('id');
    }

    /**
     * How many executions of one pipeline the filters select, from the
     * rollup — what the price table says above its rows, without counting
     * ~2 million of them on every page. From where the pipeline's executions
     * are still kept, so it counts what the list can show. Null when a
     * search is set: the rollup holds no text.
     */
    public function countFromRollup(string $pipeline): ?int
    {
        if ($this->reference !== null) {
            return null;
        }

        if ($this->process !== null && ! in_array($pipeline, SplitFiscalFlows::pipelinesOf($this->digibeeBoard, $this->process), true)) {
            return 0;
        }

        $seconds = SplitFiscalRollup::BUCKET_SECONDS;
        $kept = CarbonImmutable::now()->subHours($this->digibeeBoard->detailRetentionHours($pipeline))->getTimestamp();
        $from = max($this->from->getTimestamp(), intdiv($kept + $seconds - 1, $seconds) * $seconds);

        $query = SplitFiscalRollup::query()
            ->where('pipeline', $pipeline)
            ->where('bucket_at', '>=', CarbonImmutable::createFromTimestampUTC($from))
            ->where('bucket_at', '<=', $this->to);

        if ($this->status !== 'all') {
            $query->where('outcome', $this->status);
        }

        if ($this->destination !== null) {
            $query->where('destination', $this->destination);
        }

        return (int) $query->sum('executions');
    }

    /**
     * The board's `detail_note` when the period is longer than some
     * pipeline in scope keeps its single executions (VTEX's stock and price,
     * 24 hours): the feed lists less than the numbers count.
     *
     * @param  list<string>|null  $pipelines  the scope; the process filter's, or the board's, by default
     */
    public function detailNote(?array $pipelines = null): ?string
    {
        $note = $this->digibeeBoard->config('detail_note');
        $pipelines ??= $this->process !== null
            ? SplitFiscalFlows::pipelinesOf($this->digibeeBoard, $this->process)
            : SplitFiscalFlows::pipelines($this->digibeeBoard);

        if (! is_string($note) || $pipelines === []) {
            return null;
        }

        return (self::PERIODS[$this->period][1] ?? 24) > $this->digibeeBoard->shortestDetailRetentionHours($pipelines) ? $note : null;
    }

    public function lastSync(): ?SplitFiscalSync
    {
        return SplitFiscalSync::lastFinished($this->digibeeBoard);
    }

    public function lastSucceeded(): ?SplitFiscalSync
    {
        return SplitFiscalSync::lastSucceeded($this->digibeeBoard);
    }

    /**
     * What the poll compares: the board's newest finished read. The board is
     * rendered again only once a newer one exists.
     */
    public static function version(DigibeeBoard $board): int
    {
        return (int) SplitFiscalSync::query()->forBoard($board)->whereNotNull('finished_at')->max('id');
    }

    /** The period, and the process and the destination when chosen. */
    private function scoped(Builder $query): Builder
    {
        $query->where('executed_at', '>=', $this->from)->where('executed_at', '<=', $this->to);

        if ($this->destination !== null) {
            $query->where('destination', $this->destination);
        }

        return $this->process !== null
            ? $query->whereIn('pipeline', SplitFiscalFlows::pipelinesOf($this->digibeeBoard, $this->process))
            : $query->forBoard($this->digibeeBoard);
    }

    /** Most frequent error messages shown under each step. */
    public const TOP_ERRORS = 3;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $stepStats = null;

    /**
     * Per pipeline: totals by outcome, average time, and the last execution —
     * over the period, whatever process is filtered (the cards always show
     * every process; the filter narrows the chart and the feed).
     *
     * @return array<string, array{total: int, success: int, error: int, unknown: int, avg_ms: ?int, last_at: ?CarbonImmutable, last_outcome: ?SplitFiscalOutcome, errors: list<array{detail: string, count: int}>, destinations: array<string, int>}>
     */
    private function stepStats(): array
    {
        if ($this->stepStats !== null) {
            return $this->stepStats;
        }

        $pipelines = SplitFiscalFlows::pipelines($this->digibeeBoard);
        $stats = array_fill_keys($pipelines, ['total' => 0, 'success' => 0, 'error' => 0, 'unknown' => 0, 'avg_ms' => null, 'last_at' => null, 'last_outcome' => null, 'errors' => [], 'destinations' => []]);
        $elapsed = array_fill_keys($pipelines, [0, 0]);

        // Counted from the five-minute rollup, never from the executions
        // (`RollUpSplitFiscalExecutions`).
        $rollups = fn (string $model) => $model::query()->toBase()
            ->whereIn('pipeline', $pipelines)
            ->where('bucket_at', '>=', $this->from)
            ->where('bucket_at', '<=', $this->to);

        $rows = $rollups(SplitFiscalRollup::class)
            ->groupBy('pipeline', 'outcome')
            ->selectRaw('pipeline, outcome, sum(executions) as total, sum(elapsed_sum) as elapsed_sum, sum(elapsed_count) as elapsed_count')
            ->get();

        foreach ($rows as $row) {
            $stats[$row->pipeline][$row->outcome] = (int) $row->total;
            $stats[$row->pipeline]['total'] += (int) $row->total;
            $elapsed[$row->pipeline][0] += (int) $row->elapsed_sum;
            $elapsed[$row->pipeline][1] += (int) $row->elapsed_count;
        }

        // Where the calls really went, when the board routes them (SVL ⇄
        // ERP: SAP or Viasoft, by store). Every destination is listed, a zero
        // included, so a card says "Viasoft 0" rather than nothing.
        $destinations = array_keys(SplitFiscalFlows::destinations($this->digibeeBoard));

        if ($destinations !== []) {
            foreach ($pipelines as $pipeline) {
                $stats[$pipeline]['destinations'] = array_fill_keys($destinations, 0);
            }

            $routed = $rollups(SplitFiscalRollup::class)
                ->whereIn('destination', $destinations)
                ->groupBy('pipeline', 'destination')
                ->selectRaw('pipeline, destination, sum(executions) as total')
                ->get();

            foreach ($routed as $row) {
                $stats[$row->pipeline]['destinations'][$row->destination] = (int) $row->total;
            }
        }

        // What failed, by the ERP's own message folded into its family — the
        // cards' "principais erros", which is the catalogue the integration
        // team reads first.
        $errors = $rollups(SplitFiscalErrorRollup::class)
            ->groupBy('pipeline', 'family')
            ->selectRaw('pipeline, family, sum(executions) as total')
            ->get();

        $families = [];

        foreach ($errors as $row) {
            $families[$row->pipeline][(string) $row->family] = (int) $row->total;
        }

        foreach ($families as $pipeline => $counts) {
            arsort($counts);

            foreach (array_slice($counts, 0, self::TOP_ERRORS, true) as $detail => $count) {
                $stats[$pipeline]['errors'][] = ['detail' => (string) $detail, 'count' => $count];
            }
        }

        foreach ($pipelines as $pipeline) {
            [$sum, $count] = $elapsed[$pipeline];
            $stats[$pipeline]['avg_ms'] = $count > 0 ? (int) round($sum / $count) : null;

            $last = SplitFiscalExecution::query()
                ->where('pipeline', $pipeline)
                ->where('executed_at', '>=', $this->from)
                ->latest('executed_at')
                ->first(['outcome', 'executed_at']);

            if ($last !== null) {
                $stats[$pipeline]['last_at'] = CarbonImmutable::instance($last->executed_at);
                $stats[$pipeline]['last_outcome'] = $last->outcome;
            }
        }

        return $this->stepStats = $stats;
    }
}
