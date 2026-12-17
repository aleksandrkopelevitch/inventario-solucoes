<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * How many errors of one pipeline fell in one five-minute bucket, by message
 * family (`ExecutionOutcome::family()`) — the cards' "principais erros". Each
 * is an error already counted in `SplitFiscalRollup`; only errors with a
 * message are here. Written by `RollUpSplitFiscalExecutions`, pruned like the
 * counts.
 */
class SplitFiscalErrorRollup extends Model
{
    use MassPrunable;

    public $timestamps = false;

    protected $fillable = [
        'pipeline',
        'bucket_at',
        'family',
        'executions',
    ];

    protected function casts(): array
    {
        return [
            'bucket_at'  => 'datetime',
            'executions' => 'integer',
        ];
    }

    public function prunable(): Builder
    {
        return SplitFiscalRollup::pastRetention(static::query());
    }
}
