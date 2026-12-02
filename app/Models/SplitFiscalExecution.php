<?php

namespace App\Models;

use App\Enums\SplitFiscalOutcome;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * One execution of a Split Fiscal pipeline, copied from Digibee by
 * `SyncSplitFiscalExecutions` for the dashboard to read. `request` and
 * `response` are stored already redacted — nothing unredacted reaches the
 * database, so no screen built on it (the magic link included) can leak it.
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
        $query->select(['id', 'execution_key', 'pipeline', 'pipeline_version', 'executed_at', 'status_code', 'outcome', 'elapsed_ms', 'reference', 'detail']);
    }

    public function prunable(): Builder
    {
        return static::query()->where('executed_at', '<', now()->subDays((int) config('split_fiscal.retention_days')));
    }
}
