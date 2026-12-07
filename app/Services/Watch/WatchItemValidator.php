<?php

namespace App\Services\Watch;

use App\Enums\WatchKind;
use App\Enums\WatchRisk;
use App\Enums\WatchStatement;
use App\Models\WatchRule;
use App\Support\Fold;
use App\Support\Watch\DateLiteral;
use App\Support\Watch\PageScan;
use App\Support\Watch\PeriodLiteral;
use App\Support\Watch\SourceStatus;
use App\Support\Watch\WatchFinding;
use App\Support\Watch\WatchLine;
use App\Support\Watch\WatchSection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * The anti-invention guard. Spec: docs-and-specs/proactive-watch.md §4.4.
 *
 * The evidence is the page's own lines, taken by number, so it cannot be a
 * paraphrase. Every literal must be inside that evidence and is parsed here.
 *
 * A bad LITERAL costs the item that literal, not the item: a task whose date
 * cannot be proven is still a task, shown as "Sem data". Dropping it would be
 * the silent miss this feature exists to prevent. An item is rejected only when
 * nothing on the page stands behind it.
 */
class WatchItemValidator
{
    private const MAX_EVIDENCE_LINES = 12;

    public function __construct(private readonly OwnerResolver $owners) {}

    /**
     * Sorts the model's items into `$scan`.
     *
     * @param  array<mixed>  $items
     * @param  list<WatchSection>  $sections  the ones this call was given
     * @param  ?Collection<int, WatchRule>  $rules  the ones it was told about, by id
     */
    public function collect(array $items, array $sections, PageScan $scan, ?Collection $rules = null): void
    {
        /** @var array<int, array{WatchLine, WatchSection}> $lines */
        $lines = [];

        foreach ($sections as $section) {
            foreach ($section->lines as $line) {
                $lines[$line->number] = [$line, $section];
            }
        }

        foreach ($items as $item) {
            $finding = is_array($item) ? $this->check($item, $lines) : 'item ilegível';
            $rule = is_array($item) && is_numeric($item['rule'] ?? null) ? $rules?->get((int) $item['rule']) : null;

            match (true) {
                is_string($finding)                                => $scan->rejections[] = ['title' => is_array($item) ? Str::limit($this->string($item, 'title') ?? '(sem título)', 120) : '(sem título)', 'reason' => $finding],
                $finding->statement === WatchStatement::Historical => $scan->historical++,
                SourceStatus::isClosed($finding->status)           => $this->close($scan, $finding),
                $this->isPhase($item, $finding)                    => $scan->phases[] = $finding->title,
                // Before the rules, so switching one off never brings these to the board.
                $finding->isOutside() => $scan->outside[] = $finding,
                // A rule that was not given, or is about another kind, hides nothing.
                $rule?->kind === $finding->kind => $scan->held[] = [$finding, $rule],
                default                         => $scan->findings[] = $finding,
            };
        }
    }

    private function close(PageScan $scan, WatchFinding $finding): void
    {
        $scan->closed++;
        $scan->done[] = $finding;
    }

    /**
     * A phase of a project's schedule is followed in the project, not here (the
     * user, 2026-12-07). The call is the model's, so the report lists the titles
     * it left out. Something that expires is never a phase.
     *
     * @param  array<mixed>  $item
     */
    private function isPhase(array $item, WatchFinding $finding): bool
    {
        return ($item['project_phase'] ?? false) === true && $finding->kind === WatchKind::Task;
    }

    /**
     * @param  array<mixed>  $item
     * @param  array<int, array{WatchLine, WatchSection}>  $lines
     * @return WatchFinding|string the finding, or why there is none
     */
    private function check(array $item, array $lines): WatchFinding|string
    {
        $kind = WatchKind::tryFrom((string) $this->string($item, 'kind'));
        $statement = WatchStatement::tryFrom((string) $this->string($item, 'statement'));

        if (! in_array($kind, WatchKind::extractable(), true) || $statement === null) {
            return 'tipo desconhecido';
        }

        $cited = $this->numbers($item, 'evidence');

        if ($cited === []) {
            return 'sem linha de evidência';
        }

        if (array_diff($cited, array_keys($lines)) !== []) {
            return 'cita uma linha que não existe';
        }

        // The item's own line first: it is what the link, the quote and a
        // replaced title should show, and the model cites in page order.
        $home = $this->home($item, $kind, $cited, $lines);
        $notes = [];

        // Half a page cited would let a date and an owner meet from anywhere on
        // it. The lines nearest the item's own stay; the item does too: one run
        // lost the Amigo Leo token's expiration to this limit (2026-12-07).
        if (count($cited) > self::MAX_EVIDENCE_LINES) {
            $cited = collect($cited)->sortBy(fn (int $n): int => abs($n - $home))->take(self::MAX_EVIDENCE_LINES)->sort()->values()->all();
            $notes[] = 'trecho longo demais, reduzido às linhas mais próximas';
        }

        $cited = [$home, ...array_values(array_diff($cited, [$home]))];
        $evidence = implode("\n", array_map(fn (int $n): string => $lines[$n][0]->text, $cited));

        $literal = function (string $key, string $label) use ($item, $evidence, &$notes): ?string {
            $value = $this->string($item, $key);

            if ($value !== null && ! $this->contains($evidence, $value)) {
                $notes[] = "{$label} fora do trecho citado, ignorado: \"" . Str::limit($value, 60) . '"';

                return null;
            }

            return $value;
        };

        $due = $this->date($literal('due', 'prazo'), $evidence, 'prazo', $notes);
        $lastDone = $this->date($literal('last_done', 'última vez'), $evidence, 'última vez', $notes, allowStart: true);
        $periodText = $literal('period', 'período');
        $period = $periodText !== null ? PeriodLiteral::parse($periodText) : null;

        if ($kind === WatchKind::Recurring && $period === null) {
            return 'rotina sem período de dias ou mais';
        }

        $owner = $literal('owner', 'responsável');

        $title = $this->title($this->string($item, 'title'), $evidence, $notes);
        [$homeLine, $section] = $lines[$home];

        return new WatchFinding(
            kind: $kind,
            statement: $statement,
            title: $title,
            evidence: $evidence,
            anchor: $section->anchor,
            section: $section->heading,
            due: $due,
            period: $period,
            lastDone: $lastDone,
            owners: $this->owners->resolve($owner, $evidence, ($item['owner_is_person'] ?? false) === true),
            status: $this->isTicked($cited, $lines) ? '✅ Concluído' : $literal('status', 'status'),
            impact: $this->quotes($item, 'impact', $lines),
            // A task's own row is the task, not how to do it.
            instructions: array_values(array_diff($this->quotes($item, 'instructions', $lines), $homeLine->isRow() ? [$homeLine->text] : [])),
            contacts: $this->contacts($item, $lines),
            sourceNote: $literal('source_note', 'ressalva'),
            notes: $notes,
            hashes: array_map(fn (int $n): string => $lines[$n][0]->hash(), $cited),
            key: $homeLine->key(),
            // Only a task is judged. One the model did not judge goes to a person.
            risk: $kind === WatchKind::Task ? WatchRisk::tryFrom((string) $this->string($item, 'risk')) ?? WatchRisk::Unsure : null,
        );
    }

    /**
     * Every checkbox the item cites is ticked. One that is not keeps it open: a
     * done step quoted for context must not close the next one.
     *
     * @param  list<int>  $cited
     * @param  array<int, array{WatchLine, WatchSection}>  $lines
     */
    private function isTicked(array $cited, array $lines): bool
    {
        $boxes = array_filter(array_map(fn (int $n): ?bool => $lines[$n][0]->ticked, $cited), is_bool(...));

        return $boxes !== [] && ! in_array(false, $boxes, true);
    }

    /**
     * Which of the cited lines IS the item, when the others only give context:
     * the one with its status, owner, date or period, a table row before prose.
     * What expires is its date, so there the date comes first.
     *
     * @param  array<mixed>  $item
     * @param  non-empty-list<int>  $cited
     * @param  array<int, array{WatchLine, WatchSection}>  $lines
     */
    private function home(array $item, WatchKind $kind, array $cited, array $lines): int
    {
        $rows = array_values(array_filter($cited, fn (int $n): bool => $lines[$n][0]->isRow()));

        foreach ($kind === WatchKind::Expiration ? ['due', 'status', 'owner', 'period'] : ['status', 'owner', 'due', 'period'] as $key) {
            $literal = $this->string($item, $key);

            foreach ($literal === null ? [] : [...$rows, ...$cited] as $n) {
                if ($this->contains($lines[$n][0]->text, $literal)) {
                    return $n;
                }
            }
        }

        if (count($rows) === 1) {
            return $rows[0];
        }

        // "Pendências:" introduces every item under it and is none of them.
        $own = array_values(array_filter($cited, fn (int $n): bool => ! str_ends_with(rtrim($lines[$n][0]->text, ' *_'), ':')));
        $boxes = array_values(array_filter($own, fn (int $n): bool => $lines[$n][0]->ticked !== null));

        return $boxes[0] ?? $own[0] ?? $cited[0];
    }

    /** @param list<string> $notes */
    private function date(?string $literal, string $evidence, string $label, array &$notes, bool $allowStart = false): ?DateLiteral
    {
        if ($literal === null) {
            return null;
        }

        // "Emitido em 01/12/2026, válido até 01/12/2027": quoted whole, the limit
        // is what follows the word that says so. Two dates and no such word is
        // a choice nobody made.
        if (count(DateLiteral::literals($literal)) > 1 && preg_match('/^.*\b(at[eé]|vence\w*|expira\w*|prazo)\b(.+)$/isu', $literal, $m) === 1) {
            $literal = trim($m[2]);
        }

        $date = count(DateLiteral::literals($literal)) > 1 ? null : DateLiteral::parse($literal);

        if ($date === null) {
            $notes[] = "{$label} sem uma data completa, ignorado: \"" . Str::limit($literal, 60) . '"';

            return null;
        }

        // "A partir de 07/01/2027" is when something starts. Looked for right
        // before the literal on the page, since the model may quote the date alone.
        $at = mb_strpos($this->flat($evidence), $this->flat($literal));
        $before = mb_substr($this->flat($evidence), max(0, (int) $at - 16), min(16, (int) $at)) . $this->flat($literal);

        if (! $allowStart && preg_match('/\b(a partir d[eo]|desde|emitid[oa] em|criad[oa] em)\s*[^\d]{0,4}\d/', $before) === 1 && preg_match('/\b(ate|vence|expira)/', $this->flat($literal)) !== 1) {
            $notes[] = "{$label} é uma data de início, ignorado: \"" . Str::limit($literal, 60) . '"';

            return null;
        }

        return $date;
    }

    /**
     * The one thing the model writes. A number it did not read on the page would
     * be an invented fact in the most visible place, so the quote takes over.
     *
     * @param  list<string>  $notes
     */
    private function title(?string $title, string $evidence, array &$notes): string
    {
        preg_match_all('/\d+/', (string) $title, $numbers);
        $unknown = array_filter($numbers[0], fn (string $n): bool => preg_match('/(?<!\d)' . $n . '(?!\d)/', $evidence) !== 1);

        if ($title === null || $unknown !== []) {
            $notes[] = 'título trocado pelo trecho da página';

            return Str::limit(strtok($evidence, "\n") ?: $evidence, 100);
        }

        return Str::limit($title, 100);
    }

    /**
     * @param  array<mixed>  $item
     * @param  array<int, array{WatchLine, WatchSection}>  $lines
     * @return list<string>
     */
    private function quotes(array $item, string $key, array $lines): array
    {
        return array_values(array_map(
            fn (int $n): string => $lines[$n][0]->text,
            array_filter($this->numbers($item, $key), fn (int $n): bool => isset($lines[$n])),
        ));
    }

    /**
     * @param  array<mixed>  $item
     * @param  array<int, array{WatchLine, WatchSection}>  $lines
     * @return list<string>
     */
    private function contacts(array $item, array $lines): array
    {
        $cited = [...$this->numbers($item, 'evidence'), ...$this->numbers($item, 'impact'), ...$this->numbers($item, 'instructions')];
        $text = implode("\n", array_map(fn (int $n): string => isset($lines[$n]) ? $lines[$n][0]->text : '', $cited));

        return array_values(array_filter(
            array_filter((array) ($item['contacts'] ?? []), 'is_string'),
            fn (string $contact): bool => trim($contact) !== '' && $this->contains($text, $contact),
        ));
    }

    private function contains(string $text, string $literal): bool
    {
        return str_contains($this->flat($text), $this->flat($literal));
    }

    private function flat(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', Fold::text($text)));
    }

    /** @param array<mixed> $item */
    private function string(array $item, string $key): ?string
    {
        $value = $item[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * @param  array<mixed>  $item
     * @return list<int>
     */
    private function numbers(array $item, string $key): array
    {
        return array_values(array_unique(array_map('intval', array_filter((array) ($item[$key] ?? []), 'is_numeric'))));
    }
}
