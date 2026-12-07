<?php

namespace App\Support\Watch;

use App\Models\WatchItem;
use App\Support\Fold;
use Illuminate\Support\Collection;

/**
 * Cards that may be the same work written on another page. iSol only suggests;
 * a person joins them (spec §4.5), so this may be generous but not noisy.
 */
final class SimilarItems
{
    private const THRESHOLD = 0.5;

    private const LIMIT = 3;

    /** @return Collection<int, WatchItem> */
    public static function of(WatchItem $item): Collection
    {
        $words = self::words($item->title);

        if (! $item->isOpen() || $item->joined_to_id !== null || count($words) < 2) {
            return collect();
        }

        return WatchItem::query()
            ->onBoard()
            ->open()
            ->with('page:id,notebook_id,title,slug', 'page.notebook:id,name,slug,published_at')
            ->where('kind', $item->kind)
            ->whereKeyNot($item->getKey())
            // Two lines of one page are two things: its author wrote both.
            ->where(fn ($q) => $q->whereNull('documentation_page_id')->orWhere('documentation_page_id', '<>', $item->documentation_page_id ?? 0))
            ->get()
            ->map(fn (WatchItem $other): array => [self::likeness($words, self::words($other->title)), $other])
            ->filter(fn (array $pair): bool => $pair[0] >= self::THRESHOLD)
            ->sortByDesc(fn (array $pair): float => $pair[0])
            ->take(self::LIMIT)
            ->map(fn (array $pair): WatchItem => $pair[1])
            ->values();
    }

    /**
     * @param  list<string>  $a
     * @param  list<string>  $b
     */
    private static function likeness(array $a, array $b): float
    {
        $shared = count(array_intersect($a, $b));

        return $shared < 2 ? 0.0 : $shared / count(array_unique([...$a, ...$b]));
    }

    /** @return list<string> */
    private static function words(string $text): array
    {
        preg_match_all('/[a-z0-9]{3,}/', Fold::text($text), $m);

        return array_values(array_unique(array_diff($m[0], ['que', 'com', 'para', 'por', 'dos', 'das', 'nos', 'nas', 'uma', 'sem'])));
    }
}
