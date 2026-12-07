<?php

namespace App\Actions\Watch;

use App\Enums\WatchColumn;
use App\Enums\WatchDismissal;
use App\Enums\WatchEventType;
use App\Enums\WatchKind;
use App\Enums\WatchOrigin;
use App\Enums\WatchPageState;
use App\Enums\WatchRisk;
use App\Enums\WatchStatement;
use App\Models\WatchItem;
use App\Models\WatchPageScan;
use App\Services\Watch\WatchBoard;
use App\Support\Watch\ItemPairing;
use App\Support\Watch\PageScan;
use App\Support\Watch\Placement;
use App\Support\Watch\WatchFinding;
use App\Support\Watch\WatchSection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Brings the board up to date with a fresh reading of one page.
 * Spec: docs-and-specs/proactive-watch.md §4.5.
 *
 * The page's facts are refreshed; the column, the owners, the labels and the
 * title stay as the board has them. A card is only said to be gone when its line
 * is: the model may read the same text differently twice, and the text decides.
 */
class ReconcilePage
{
    public function __construct(private readonly WatchBoard $board) {}

    /** @return int how many cards are new */
    public function handle(PageScan $scan): int
    {
        return DB::transaction(function () use ($scan) {
            $this->exposed($scan);

            // Half a reading would make the other half look gone.
            $created = $scan->error === null ? $this->items($scan) : 0;

            WatchPageScan::query()->updateOrCreate(['documentation_page_id' => $scan->page->getKey()], [
                // Without a hash, the next run reads the page again.
                'content_hash' => $scan->error === null ? WatchPageScan::hashOf($scan->page) : null,
                'items'        => count($scan->findings),
                'rejections'   => $scan->rejections,
                'error'        => $scan->error,
                'scanned_at'   => now(),
            ]);

            return $created;
        });
    }

    private function items(PageScan $scan): int
    {
        $cards = WatchItem::query()
            ->with('owners')
            ->where('documentation_page_id', $scan->page->getKey())
            ->where('origin', WatchOrigin::Extracted)
            ->doesntHave('nextCycle')
            ->orderBy('id')
            ->get()
            ->all();

        // A rule and the criterion only stop NEW cards. One that is on the board is kept
        // up to date like any other, until a person takes it out.
        $rules = array_column($scan->held, 1);
        $unruled = count($scan->findings);
        $read = [...$scan->findings, ...array_column($scan->held, 0), ...$scan->outside];
        $open = count($read);
        $findings = [...$read, ...$scan->done];
        $pairs = ItemPairing::match($cards, $findings);

        foreach ($pairs as $f => $c) {
            $this->refresh($cards[$c], $findings[$f], $f >= $open, $scan);
        }

        $gone = $this->unread(array_diff_key($cards, array_flip($pairs)), $scan);
        $fresh = $this->unknown(array_diff_key($read, $pairs), $cards);

        // A reworded line: one card without its text, one text without a card.
        foreach ($gone as $c => $card) {
            $inSection = fn (WatchFinding $f): bool => $f->kind === $card->kind && $f->anchor === $card->section_anchor;
            $candidates = array_filter($fresh, $inSection);
            $rivals = array_filter($gone, fn (WatchItem $other): bool => $other->kind === $card->kind && $other->section_anchor === $card->section_anchor);

            if ($card->isOpen() && count($candidates) === 1 && count($rivals) === 1) {
                $this->refresh($card, reset($candidates), false, $scan);
                $card->log(WatchEventType::Page, 'O texto mudou na página');
                unset($gone[$c], $fresh[key($candidates)]);
            }
        }

        foreach ($gone as $card) {
            $this->vanish($card);
        }

        $created = 0;

        foreach ($fresh as $f => $finding) {
            $card = $this->create($finding, $scan);

            match (true) {
                $finding->isOutside() => $this->board->setAside($card),
                $f < $unruled         => $created++,
                default               => $this->board->hold($card, $rules[$f - $unruled]),
            };
        }

        return $created;
    }

    /**
     * Cards the model did not bring back. The page's own lines say why.
     *
     * @param  array<int, WatchItem>  $cards
     * @return array<int, WatchItem> the ones whose line is gone
     */
    private function unread(array $cards, PageScan $scan): array
    {
        $byHash = $byKey = [];

        foreach ($scan->lines as $line) {
            $byHash[$line->hash()] = $line;

            if (($key = $line->key()) !== null) {
                $byKey[$key] = $line;
            }
        }

        foreach ($cards as $c => $card) {
            $line = $byHash[$card->fingerprint] ?? $byKey[$card->line_key] ?? null;

            if ($line === null) {
                continue;
            }

            unset($cards[$c]);
            $line->isClosed() ? $this->conclude($card) : $this->state($card, $card->completed_at === null ? WatchPageState::InSync : WatchPageState::StillOpen);
        }

        return $cards;
    }

    /**
     * Items no card stands for. One made only of lines the cards already have is
     * the same text split another way. One that brings a line of its own is new,
     * even beside a context line they all cite: a task must not be hidden by it.
     *
     * @param  array<int, WatchFinding>  $findings
     * @param  list<WatchItem>  $cards
     * @return array<int, WatchFinding>
     */
    private function unknown(array $findings, array $cards): array
    {
        $cited = array_merge(...array_map(fn (WatchItem $card): array => $card->evidence_hashes ?? [], $cards), ...[[]]);

        $own = array_map(fn (WatchItem $card): ?string => $card->fingerprint, $cards);

        return array_filter($findings, fn (WatchFinding $finding): bool => ! in_array($finding->hashes[0], $own, true)
            && array_diff($finding->hashes, $cited) !== []);
    }

    private function refresh(WatchItem $card, WatchFinding $finding, bool $done, PageScan $scan): void
    {
        $facts = $this->facts($finding, $scan);

        // The project went live, or got a date: what did not matter now does.
        if (! $done && $this->isBack($card, $finding, $scan)) {
            $this->board->readmit($card, Placement::of($finding, $this->due($finding)[0]), $finding->risk);
        }

        // Out of the board for good; only kept recognisable.
        if ($card->dismissed_at !== null) {
            $card->update($facts);
            $this->state($card, WatchPageState::InSync);

            return;
        }

        if ($done) {
            $card->update($facts);
            $this->conclude($card);

            return;
        }

        [$due, $precision] = $this->due($finding);
        $moved = $due?->getTimestamp() !== $card->source_due_at?->getTimestamp();

        if ($moved && $due !== null && $card->source_due_at !== null && $card->kind !== WatchKind::Task && $due->greaterThan($card->due_at ?? $card->source_due_at)) {
            $next = $this->board->renew($card, $due, $precision);
            $next->update([...$facts, 'source_due_at' => $due]);
            $this->board->move([$card], WatchColumn::Done, null, 'Renovação registrada na página');

            return;
        }

        $card->fill($facts);

        if ($card->completed_at !== null) {
            $this->state($card, WatchPageState::StillOpen);

            return;
        }

        if ($moved) {
            $card->fill(['due_at' => $due, 'due_precision' => $precision, 'source_due_at' => $due]);
            $card->log(WatchEventType::Date, $due === null ? 'A página não tem mais a data' : "Prazo na página: {$card->dueLabel()}");
        }

        $this->state($card, WatchPageState::InSync);

        if ($card->owners->isEmpty() && $finding->owners->people !== []) {
            $this->board->assign($card, array_keys($finding->owners->people));
        }
    }

    /** Only what iSol itself left out comes back, and not on a doubt: that would undo a person's review. */
    private function isBack(WatchItem $card, WatchFinding $finding, PageScan $scan): bool
    {
        return $card->dismissed_reason === WatchDismissal::OutOfScope
            && $finding->risk !== WatchRisk::Unsure
            && in_array($finding, $scan->findings, true);
    }

    private function create(WatchFinding $finding, PageScan $scan): WatchItem
    {
        [$due, $precision] = $this->due($finding);

        $card = new WatchItem([...$this->facts($finding, $scan),
            'kind'                  => $finding->kind,
            'origin'                => WatchOrigin::Extracted,
            'title'                 => $finding->title,
            'documentation_page_id' => $scan->page->getKey(),
            'due_at'                => $due,
            'due_precision'         => $precision,
            'source_due_at'         => $due,
        ]);

        $card->forceFill(['board_column' => Placement::of($finding, $due)])->save();
        $card->log(WatchEventType::Detected, 'Encontrado na página');
        $this->board->assign($card, array_keys($finding->owners->people));

        return $card;
    }

    /** @return array<string, mixed> what the page owns, whoever works on the item */
    private function facts(WatchFinding $finding, PageScan $scan): array
    {
        return [
            'statement'            => $finding->statement,
            'risk'                 => $finding->risk,
            'section_anchor'       => $finding->anchor,
            'section'              => $finding->section,
            'evidence'             => $finding->evidence,
            'evidence_hashes'      => $finding->hashes,
            'fingerprint'          => $finding->hashes[0],
            'line_key'             => $finding->key,
            'impact'               => $finding->impact,
            'instructions'         => $finding->instructions,
            'contacts'             => $finding->contacts,
            'source_note'          => $finding->sourceNote,
            'source_status'        => $finding->status,
            'source_owner'         => $finding->owners->literal,
            'source_names_someone' => $finding->owners->namesSomeone,
            'period_every'         => $finding->period?->every,
            'period_unit'          => $finding->period?->unit,
            'page_newest_at'       => $scan->newestDate,
            'page_retired'         => $scan->isRetired(),
        ];
    }

    /**
     * The date the page gives. For a routine that only says when it was last done,
     * the next time is that plus its period, both of them written there.
     *
     * @return array{?CarbonImmutable, ?string}
     */
    private function due(WatchFinding $finding): array
    {
        if ($finding->due !== null) {
            return [$finding->due->at, $finding->due->precision];
        }

        return $finding->kind === WatchKind::Recurring && $finding->period !== null && $finding->lastDone !== null
            ? [$finding->period->after($finding->lastDone->at), 'day']
            : [null, null];
    }

    private function conclude(WatchItem $card): void
    {
        $card->isOpen() ? $this->board->concludeFromPage($card) : $this->state($card, WatchPageState::InSync);
    }

    private function vanish(WatchItem $card): void
    {
        if ($card->isOpen() && $card->page_state !== WatchPageState::Vanished) {
            $card->log(WatchEventType::Page, 'O trecho não está mais na página');
        }

        // What iSol itself keeps out may come back, and then this matters again.
        $this->state($card, $card->isOpen() || $card->dismissed_by_rule_id !== null || $card->dismissed_reason === WatchDismissal::OutOfScope ? WatchPageState::Vanished : WatchPageState::InSync);
    }

    private function state(WatchItem $card, WatchPageState $state): void
    {
        $card->forceFill(['page_state' => $state])->save();
    }

    /** Credentials in clear text: one card per page, which names the section and never the value. */
    private function exposed(PageScan $scan): void
    {
        $card = WatchItem::query()
            ->where('documentation_page_id', $scan->page->getKey())
            ->where('kind', WatchKind::ExposedCredential)
            ->whereNull('completed_at')
            ->latest('id')
            ->first();

        if ($scan->exposed === []) {
            if ($card?->isOpen()) {
                $this->board->move([$card], WatchColumn::Done, null, 'Não há mais credencial em texto aberto na página');
            }

            return;
        }

        $evidence = collect($scan->exposed)->map(fn (WatchSection $section): string => $section->heading . ': ' . collect(array_count_values($section->exposed))
            ->map(fn (int $times, string $hint): string => $hint . ($times > 1 ? " ({$times} vezes)" : ''))->join('; '))->join("\n");

        $facts = [
            'evidence'       => $evidence,
            'fingerprint'    => hash('xxh128', $evidence),
            'section_anchor' => $scan->exposed[0]->anchor,
            'section'        => $scan->exposed[0]->heading,
        ];

        // Dismissed as a sample: it stays so until the page shows something else.
        if ($card !== null && ($card->isOpen() || $card->fingerprint === $facts['fingerprint'])) {
            $card->update($facts);

            return;
        }

        $card = new WatchItem([...$facts,
            'kind'                  => WatchKind::ExposedCredential,
            'statement'             => WatchStatement::Fact,
            'origin'                => WatchOrigin::Computed,
            'title'                 => 'Proteger credencial em texto aberto',
            'documentation_page_id' => $scan->page->getKey(),
            'instructions'          => ['Abra a página no editor, selecione o valor e use "Valor protegido". Se for só um exemplo, descarte este item.'],
        ]);

        $card->forceFill(['board_column' => WatchColumn::Triage])->save();
        $card->log(WatchEventType::Detected, 'Encontrado na página');
    }
}
