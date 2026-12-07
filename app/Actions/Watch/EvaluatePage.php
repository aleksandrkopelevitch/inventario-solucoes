<?php

namespace App\Actions\Watch;

use App\Enums\WatchDismissal;
use App\Enums\WatchOrigin;
use App\Models\DocumentationPage;
use App\Models\WatchItem;
use App\Support\Watch\ItemPairing;
use App\Support\Watch\PageScan;
use App\Support\Watch\WatchFinding;
use App\Support\Watch\WatchLine;

/**
 * Reads a page again and compares it with the board, which is what earlier readings
 * and people agreed on. Writes nothing. Run before trusting another model, prompt or rule.
 */
class EvaluatePage
{
    public function __construct(private readonly ScanPage $scan) {}

    /** @return array{scan: PageScan, expected: int, lost: list<WatchItem>, back: list<WatchItem>, extra: list<WatchFinding>, outside: list<WatchFinding>} */
    public function handle(DocumentationPage $page): array
    {
        $scan = $this->scan->handle($page, fresh: true);
        $lines = array_merge(...array_map(fn (WatchLine $line): array => [$line->hash(), $line->key()], $scan->lines), ...[[]]);

        // Only what the page still says: an edit since is not the model's doing.
        $cards = WatchItem::query()
            ->where('documentation_page_id', $page->getKey())
            ->where('origin', WatchOrigin::Extracted)
            ->doesntHave('nextCycle')
            ->orderBy('id')
            ->get()
            ->filter(fn (WatchItem $card): bool => in_array($card->fingerprint, $lines, true) || ($card->line_key !== null && in_array($card->line_key, $lines, true)))
            ->values()
            ->all();

        $held = array_column($scan->held, 0);
        $read = [...$scan->findings, ...$held, ...$scan->outside, ...$scan->done];
        $pairs = ItemPairing::match($cards, $read);
        $cited = array_merge(...array_map(fn (WatchFinding $f): array => $f->hashes, $read), ...[[]]);
        $known = array_merge(...array_map(fn (WatchItem $card): array => [$card->fingerprint, ...$card->evidence_hashes ?? []], $cards), ...[[]]);

        $expected = array_filter($cards, fn (WatchItem $card): bool => $card->dismissed_at === null);
        $wrong = array_filter($cards, fn (WatchItem $card): bool => $card->dismissed_reason === WatchDismissal::NotATask);
        $asItem = array_filter($pairs, fn (int $f): bool => $f < count($scan->findings), ARRAY_FILTER_USE_KEY);

        return [
            'scan'     => $scan,
            'expected' => $scan->error === null ? count($expected) : 0,
            // Its line inside another item is the same text split another way.
            'lost' => $scan->error !== null ? [] : array_values(array_filter($expected, fn (WatchItem $card, int $c): bool => ! in_array($c, $pairs, true) && ! in_array($card->fingerprint, $cited, true), ARRAY_FILTER_USE_BOTH)),
            'back' => array_values(array_intersect_key($wrong, array_flip($asItem))),
            // On the board and untouched: what the criterion would offer to take out.
            'outside' => array_values(array_filter($read, fn (WatchFinding $f, int $i): bool => in_array($f, $scan->outside, true) && isset($pairs[$i]) && $cards[$pairs[$i]]->isOpen() && $cards[$pairs[$i]]->kept_at === null, ARRAY_FILTER_USE_BOTH)),
            'extra'   => array_values(array_filter(array_diff_key($scan->findings, $pairs), fn (WatchFinding $f): bool => array_diff($f->hashes, $known) !== [])),
        ];
    }
}
