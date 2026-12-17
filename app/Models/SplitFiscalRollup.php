<?php

namespace App\Models;

use App\Enums\DigibeeBoard;
use App\Support\SplitFiscal\SplitFiscalFlows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * How many executions of one pipeline fell in one five-minute bucket, by
 * outcome and destination, with their elapsed time — what a board's cards and
 * chart count (`SplitFiscalBoard`). Written only by
 * `RollUpSplitFiscalExecutions`, from `split_fiscal_executions`; kept for the
 * board's `retention_days` even where the single executions are kept less
 * (`detail_retention_hours`).
 */
class SplitFiscalRollup extends Model
{
    use MassPrunable;

    /** Seconds in a bucket: the sync's own beat, and a divisor of every chart bucket. */
    public const BUCKET_SECONDS = 300;

    public $timestamps = false;

    protected $fillable = [
        'pipeline',
        'bucket_at',
        'outcome',
        'destination',
        'executions',
        'elapsed_sum',
        'elapsed_count',
    ];

    protected function casts(): array
    {
        return [
            'bucket_at'     => 'datetime',
            'executions'    => 'integer',
            'elapsed_sum'   => 'integer',
            'elapsed_count' => 'integer',
        ];
    }

    /**
     * Which bucket a timestamp column falls in, in SQL: whole `$seconds`
     * since `$start` (epoch seconds), as an integer. Both numbers are
     * integers the caller computed, written into the SQL so a select and its
     * GROUP BY are the same expression. Columns are stored in UTC without a
     * zone, which both epoch readings assume. Postgres reads the epoch with
     * `date_part` (float8), not `extract` (numeric since PG 14: same values,
     * ~1.6× slower over VTEX's millions, measured 2026-12-17); SQLite divides
     * integers, which floors for the non-negative offsets asked here.
     */
    public static function bucketIndex(string $driver, string $column, int $start, int $seconds): string
    {
        return match ($driver) {
            'pgsql'  => "floor((date_part('epoch', {$column}) - {$start}) / {$seconds})",
            'sqlite' => "((cast(strftime('%s', {$column}) as integer) - {$start}) / {$seconds})",
            default  => throw new \LogicException("The Digibee boards have no epoch expression for the {$driver} driver."),
        };
    }

    public function prunable(): Builder
    {
        return self::pastRetention(static::query());
    }

    /**
     * Each board's buckets past its `retention_days`, and those of a pipeline
     * no board lists any more past the longest one — the executions' rule.
     */
    public static function pastRetention(Builder $query): Builder
    {
        $boards = DigibeeBoard::cases();
        $longest = max(array_map(fn (DigibeeBoard $board) => (int) $board->config('retention_days'), $boards));
        $listed = array_merge([], ...array_map(fn (DigibeeBoard $board) => SplitFiscalFlows::pipelines($board), $boards));

        return $query->where(function (Builder $query) use ($boards, $longest, $listed) {
            foreach ($boards as $board) {
                $query->orWhere(fn (Builder $q) => $q->whereIn('pipeline', SplitFiscalFlows::pipelines($board))
                    ->where('bucket_at', '<', now()->subDays((int) $board->config('retention_days'))));
            }

            $query->orWhere(fn (Builder $q) => $q->whereNotIn('pipeline', $listed)->where('bucket_at', '<', now()->subDays($longest)));
        });
    }
}
