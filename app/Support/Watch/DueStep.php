<?php

namespace App\Support\Watch;

use App\Enums\WatchKind;
use App\Models\WatchItem;

/**
 * Which deadline warning an item is at: the nearest threshold it crossed, then one
 * a week while overdue (spec §7.1). The date is part of it, so a new date starts
 * over, and an item first found 11 days ahead gets the 14-day warning alone.
 */
final class DueStep
{
    /** A routine nobody concludes stops repeating itself. */
    private const RECURRING_WEEKS = 4;

    public static function of(WatchItem $item): ?string
    {
        $days = $item->daysLeft();
        $leads = (array) config("watch.lead_days.{$item->kind->value}", []);

        if ($days === null || $leads === []) {
            return null;
        }

        if ($days > max($leads)) {
            return null;
        }

        $weeks = intdiv(max(0, -$days), 7);

        if ($item->kind === WatchKind::Recurring) {
            $weeks = min($weeks, self::RECURRING_WEEKS);
        }

        $step = $weeks > 0 ? "w{$weeks}" : 'd' . min(array_filter($leads, fn (int $lead): bool => $lead >= $days));

        return $item->due_at->setTimezone((string) config('app.display_timezone'))->format('Y-m-d') . ':' . $step;
    }
}
