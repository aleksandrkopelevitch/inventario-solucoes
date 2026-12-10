<?php

namespace App\Models;

use App\Enums\DigibeeBoard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One read of a board's pipelines from Digibee — by the schedule or by the
 * "Atualizar agora" button. Per board (`board`, App\Enums\DigibeeBoard): the
 * last successful one is where that board's next window starts and what its
 * "Atualizado há…" says.
 */
class SplitFiscalSync extends Model
{
    use MassPrunable;

    public const TRIGGER_SCHEDULE = 'schedule';

    public const TRIGGER_BUTTON = 'button';

    protected $fillable = [
        'board',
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
            'board'       => DigibeeBoard::class,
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

    public function scopeForBoard(Builder $query, DigibeeBoard $board): void
    {
        $query->where('board', $board->value);
    }

    public static function lastSucceeded(DigibeeBoard $board): ?self
    {
        return static::query()->forBoard($board)->succeeded()->latest('id')->first();
    }

    /** The last run that finished, well or not — what the board's notice reads. */
    public static function lastFinished(DigibeeBoard $board): ?self
    {
        return static::query()->forBoard($board)->whereNotNull('finished_at')->latest('id')->first();
    }

    /** Each board's reads, kept as long as that board keeps its executions. */
    public function prunable(): Builder
    {
        return static::query()->where(function (Builder $query) {
            foreach (DigibeeBoard::cases() as $board) {
                $query->orWhere(fn (Builder $q) => $q->forBoard($board)
                    ->where('created_at', '<', now()->subDays((int) $board->config('retention_days'))));
            }
        });
    }
}
