<?php

namespace App\Models;

use App\Enums\DigibeeBoard;
use App\Enums\SplitFiscalOutcome;
use App\Support\SplitFiscal\SplitFiscalFlows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * One execution of a monitored pipeline — any board's (App\Enums\DigibeeBoard;
 * a pipeline belongs to one board, so its name says which) — copied from
 * Digibee by `SyncSplitFiscalExecutions` for the dashboard to read. `request` and
 * `response` are stored already redacted (`ExecutionReading`): credentials on
 * every board, personal data too on a shareable one — so no screen built on
 * it, the magic link included, can leak what it must not show.
 */
class SplitFiscalExecution extends Model
{
    use MassPrunable;

    protected $fillable = [
        'execution_key',
        'pipeline',
        'pipeline_version',
        'executed_at',
        'status_code',
        'outcome',
        'destination',
        'elapsed_ms',
        'reference',
        'detail',
        'request',
        'response',
    ];

    protected function casts(): array
    {
        return [
            'executed_at' => 'datetime',
            'status_code' => 'integer',
            'elapsed_ms'  => 'integer',
            'outcome'     => SplitFiscalOutcome::class,
        ];
    }

    /** Everything but the payloads — what a list needs. */
    public function scopeWithoutPayloads(Builder $query): void
    {
        $query->select(['id', 'execution_key', 'pipeline', 'pipeline_version', 'executed_at', 'status_code', 'outcome', 'destination', 'elapsed_ms', 'reference', 'detail']);
    }

    /** Only the board's own pipelines — the scope of every query a board makes. */
    public function scopeForBoard(Builder $query, DigibeeBoard $board): void
    {
        $query->whereIn('pipeline', SplitFiscalFlows::pipelines($board));
    }

    public function belongsToBoard(DigibeeBoard $board): bool
    {
        return in_array($this->pipeline, SplitFiscalFlows::pipelines($board), true);
    }

    /**
     * Each board's executions past their pipeline's retention (`detail_retention_hours`,
     * else the board's `retention_days`), and those of a pipeline no board
     * lists any more past the longest one. Pruned hourly: VTEX's stock and
     * price keep 24 hours, ~3.9 million rows a day.
     */
    public function prunable(): Builder
    {
        $boards = DigibeeBoard::cases();
        $longest = max(array_map(fn (DigibeeBoard $board) => (int) $board->config('retention_days'), $boards));
        $listed = array_merge([], ...array_map(fn (DigibeeBoard $board) => SplitFiscalFlows::pipelines($board), $boards));

        return static::query()->where(function (Builder $query) use ($boards, $longest, $listed) {
            foreach ($boards as $board) {
                // One clause per distinct retention, not per pipeline.
                $byHours = [];

                foreach (SplitFiscalFlows::pipelines($board) as $pipeline) {
                    $byHours[$board->detailRetentionHours($pipeline)][] = $pipeline;
                }

                foreach ($byHours as $hours => $pipelines) {
                    $query->orWhere(fn (Builder $q) => $q->whereIn('pipeline', $pipelines)
                        ->where('executed_at', '<', now()->subHours($hours)));
                }
            }

            $query->orWhere(fn (Builder $q) => $q->whereNotIn('pipeline', $listed)->where('executed_at', '<', now()->subDays($longest)));
        });
    }
}
