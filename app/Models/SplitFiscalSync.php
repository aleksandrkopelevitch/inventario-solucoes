<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One read of the Split Fiscal pipelines from Digibee — by the schedule or by
 * the "Atualizar agora" button. The last successful one is where the next
 * window starts and what the board's "Atualizado há…" says.
 */
class SplitFiscalSync extends Model
{
    use MassPrunable;

    public const TRIGGER_SCHEDULE = 'schedule';

    public const TRIGGER_BUTTON = 'button';

    protected $fillable = [
        'trigger',
        'window_from',
        'window_to',
        'fetched',
        'truncated',
        'error',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'window_from' => 'datetime',
            'window_to'   => 'datetime',
            'started_at'  => 'datetime',
            'finished_at' => 'datetime',
            'fetched'     => 'integer',
            'truncated'   => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeSucceeded(Builder $query): void
    {
        $query->whereNotNull('finished_at')->whereNull('error');
    }

    public static function lastSucceeded(): ?self
    {
        return static::query()->succeeded()->latest('id')->first();
    }

    /** The last run that finished, well or not — what the board's notice reads. */
    public static function lastFinished(): ?self
    {
        return static::query()->whereNotNull('finished_at')->latest('id')->first();
    }

    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays((int) config('split_fiscal.retention_days')));
    }
}
