<?php

namespace App\Actions\Watch;

use App\Enums\WatchPageState;
use App\Models\User;
use App\Models\WatchRule;
use App\Services\Watch\WatchBoard;
use Illuminate\Support\Facades\DB;

/** Switches a rule off: what it held is back, except what the page no longer says. */
class RetireRule
{
    public function __construct(private readonly WatchBoard $board) {}

    /** @return int how many items came back */
    public function handle(WatchRule $rule, User $by): int
    {
        return DB::transaction(function () use ($rule, $by) {
            $rule->forceFill(['disabled_at' => now(), 'disabled_by_id' => $by->getKey()])->save();
            $items = $rule->held()->where('page_state', '<>', WatchPageState::Vanished)->get();
            $items->each(fn ($item) => $this->board->release($item, $by));

            return $items->count();
        });
    }
}
