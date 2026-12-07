<?php

namespace App\Support\Watch;

use App\Models\WatchItem;

/**
 * Which card each item of a fresh reading is. Spec: docs-and-specs/proactive-watch.md §4.5.
 *
 * By the page's lines, never by the title, which the model words anew each time:
 * between two readings of the same text only a third of the titles were equal.
 */
final class ItemPairing
{
    private const SAME_LINE = 3000;

    private const SAME_KEY = 2000;

    private const SHARED_LINES = 1000;

    /**
     * One to one, within a kind, the strongest pair first.
     *
     * @param  list<WatchItem>  $cards
     * @param  list<WatchFinding>  $findings
     * @return array<int, int> index of the finding → index of its card
     */
    public static function match(array $cards, array $findings): array
    {
        // A line several cards cite is context ("Pendências:") and tells none of them apart.
        $cited = array_count_values(array_merge(...array_map(fn (WatchItem $card): array => array_values(array_unique($card->evidence_hashes ?? [])), $cards), ...[[]]));
        $scores = [];

        foreach ($cards as $c => $card) {
            $own = array_filter($card->evidence_hashes ?? [], fn (string $hash): bool => $cited[$hash] === 1);

            foreach ($findings as $f => $finding) {
                if ($card->kind !== $finding->kind) {
                    continue;
                }

                $shared = count(array_intersect($own, $finding->hashes));
                $score = match (true) {
                    $card->fingerprint !== null && $card->fingerprint === ($finding->hashes[0] ?? null) => self::SAME_LINE,
                    $card->line_key !== null && $card->line_key === $finding->key                       => self::SAME_KEY,
                    // Not for a card already dealt with: a new task beside a dismissed one would go with it.
                    $shared > 0 && $card->isOpen() => self::SHARED_LINES,
                    default                        => 0,
                };

                if ($score > 0) {
                    $scores[] = [$score + $shared, $c, $f];
                }
            }
        }

        usort($scores, fn (array $a, array $b): int => [$b[0], $a[1], $a[2]] <=> [$a[0], $b[1], $b[2]]);
        $pairs = [];

        foreach ($scores as [, $c, $f]) {
            if (! isset($pairs[$f]) && ! in_array($c, $pairs, true)) {
                $pairs[$f] = $c;
            }
        }

        return $pairs;
    }
}
