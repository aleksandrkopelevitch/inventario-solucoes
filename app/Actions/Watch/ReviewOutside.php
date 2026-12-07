<?php

namespace App\Actions\Watch;

use App\Models\User;
use App\Models\WatchItem;
use App\Services\Watch\WatchBoard;
use Illuminate\Support\Facades\DB;

/** A person's answer about what is on the board and outside the criterion: the ticked leave, the others are confirmed. */
class ReviewOutside
{
    public function __construct(private readonly WatchBoard $board) {}

    /**
     * @param  list<int>  $shown  the items the screen listed
     * @param  list<int>  $ticked  the ones that leave the board
     * @return int how many left
     */
    public function handle(array $shown, array $ticked, User $by): int
    {
        return DB::transaction(function () use ($shown, $ticked, $by) {
            // Asked again: somebody may have started on one since the screen was drawn.
            [$leave, $stay] = WatchItem::query()->outside()->whereKey($shown)->get()
                ->partition(fn (WatchItem $item): bool => in_array($item->getKey(), $ticked, true));

            $leave->each(fn (WatchItem $item) => $this->board->setAside($item, $by));
            $stay->each(fn (WatchItem $item) => $this->board->confirm($item, $by));

            return $leave->count();
        });
    }
}
