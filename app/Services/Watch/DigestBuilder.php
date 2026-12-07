<?php

namespace App\Services\Watch;

use App\Enums\WatchColumn;
use App\Enums\WatchEventType;
use App\Enums\WatchKind;
use App\Enums\WatchOrigin;
use App\Enums\WatchPageState;
use App\Enums\WatchStatement;
use App\Models\WatchItem;
use App\Models\WatchMail;
use App\Models\WatchPageScan;
use App\Support\Watch\Digest;
use App\Support\Watch\DueStep;
use App\Support\Watch\MailQuote;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What the watch has to say by mail. Spec: docs-and-specs/proactive-watch.md §7.2.
 *
 * Daily: only what is new, or nothing at all. Weekly: the numbers, the dates, what
 * has no owner and what stopped. No list is longer than LIMIT; the board has the rest.
 */
class DigestBuilder
{
    private const LIMIT = 10;

    private const STALLED_DAYS = 30;

    /** Null when nothing happened since the last mail. */
    public function daily(): ?Digest
    {
        $alerts = $this->alerts();
        $fresh = $this->fresh()->reject(fn (WatchItem $item): bool => $alerts->has($item->getKey()));
        [$exposed, $fresh] = $fresh->partition(fn (WatchItem $item): bool => $item->kind === WatchKind::ExposedCredential);

        if ($alerts->isEmpty() && $fresh->isEmpty() && $exposed->isEmpty()) {
            return null;
        }

        [$overdue, $ahead] = $alerts->partition(fn (WatchItem $item): bool => $item->isOverdue());
        [$soon, $later] = $ahead->partition(fn (WatchItem $item): bool => $item->daysLeft() <= 7);

        $sections = array_values(array_filter([
            $this->section('Credencial em texto aberto', $exposed, ['kind' => WatchKind::ExposedCredential->value]),
            $this->section('Vencidos', $overdue, ['due' => 'overdue'], detailed: true),
            $this->section('Vencem em até 7 dias', $soon, ['due' => '30'], detailed: true),
            $this->section('Próximos prazos', $later, ['due' => '90'], detailed: true),
            $this->section('Novos itens', $fresh, []),
        ]));

        return new Digest(
            weekly: false,
            subject: $this->subject($exposed->concat($alerts->values()), $fresh),
            numbers: [],
            sections: $sections,
            review: [],
            alerts: $this->steps($alerts, $sections),
        );
    }

    public function weekly(): Digest
    {
        $numbers = $this->numbers();
        $alerts = $this->alerts();
        $dated = $this->open()->where('due_at', '<', now()->addDays(90))->get()->sortBy('due_at');
        // Nothing is new before the first mail: that one is the starting point.
        $fresh = $this->fresh()->whereNotIn('id', $dated->modelKeys());

        $facts = fn (): Builder => $this->open()->where('statement', WatchStatement::Fact)->orderBy('created_at')->orderBy('id');
        // Each item once, in the section that says the most about it.
        $all = $facts()->withoutOwner()->get();
        $ownerless = $all->whereNotIn('id', [...$dated->modelKeys(), ...$fresh->pluck('id')]);
        $stalled = $facts()
            ->whereIn('board_column', [WatchColumn::ToDo, WatchColumn::InProgress, WatchColumn::Waiting])
            ->whereDoesntHave('events', fn (Builder $q) => $q->where('created_at', '>=', now()->subDays(self::STALLED_DAYS)))
            ->get()
            ->whereNotIn('id', [...$dated->modelKeys(), ...$ownerless->modelKeys()]);

        $overdue = $numbers['overdue']['count'];
        $sections = array_values(array_filter([
            $this->section('Vencidos e próximos 90 dias', $dated, [], detailed: true),
            $this->section('Novos desde o último e-mail', $fresh, []),
            $this->section($ownerless->count() < $all->count() ? 'Outros itens sem responsável' : 'Itens sem responsável', $ownerless, ['missing' => 'owner']),
            $this->section('Parados há mais de ' . self::STALLED_DAYS . ' dias', $stalled, []),
        ]));

        return new Digest(
            weekly: true,
            subject: "[iSol] Resumo da semana: {$numbers['open']['count']} em aberto" . match ($overdue) {
                0       => '',
                1       => ', 1 vencido',
                default => ", {$overdue} vencidos",
            },
            numbers: $numbers,
            sections: $sections,
            review: $this->review(),
            alerts: $this->steps($alerts, $sections),
        );
    }

    /** @return Builder<WatchItem> */
    private function open(): Builder
    {
        return WatchItem::query()->onBoard()->open()->with(['owners:id,name', 'page:id,notebook_id,title,slug', 'page.notebook:id,name,slug,published_at']);
    }

    /**
     * Items that crossed a deadline warning nobody was told about. A question or a
     * recommendation has none until a person acts on it (Decision 4), and neither
     * has an item whose text is gone.
     *
     * @return Collection<int, WatchItem> by id, the soonest first
     */
    private function alerts(): Collection
    {
        return $this->open()
            ->whereNotNull('due_at')
            ->where('page_state', '<>', WatchPageState::Vanished)
            ->where(fn (Builder $q) => $q->where('statement', WatchStatement::Fact)->orWhereNotNull('kept_at'))
            ->get()
            ->filter(fn (WatchItem $item): bool => ! in_array(DueStep::of($item), [null, $item->last_alert], true))
            ->sortBy('due_at')
            ->keyBy('id')
            ->toBase();
    }

    /**
     * The warnings this mail really gives: one cut off a long list was not given,
     * and goes out tomorrow.
     *
     * @param  Collection<int, WatchItem>  $alerts
     * @param  list<array{lines: list<array<string, mixed>>}>  $sections
     * @return array<int, string>
     */
    private function steps(Collection $alerts, array $sections): array
    {
        $shown = array_filter(array_column(array_merge(...array_column($sections, 'lines')), 'id'));

        return $alerts->only($shown)->map(fn (WatchItem $item): string => (string) DueStep::of($item))->all();
    }

    /** What iSol found, or brought back, since the last mail. A next cycle is not news, nor is what a person typed. */
    private function fresh(): Collection
    {
        $since = WatchMail::query()->max('sent_at');

        return $since === null ? collect() : $this->open()
            ->where(fn (Builder $q) => $q
                ->where('created_at', '>', $since)
                ->orWhereHas('events', fn (Builder $e) => $e->where('type', WatchEventType::Restored)->whereNull('user_id')->where('created_at', '>', $since)))
            ->where('origin', '<>', WatchOrigin::Manual)
            ->whereNull('previous_item_id')
            ->orderBy('id')
            ->get()
            ->toBase();
    }

    /**
     * @param  Collection<int, WatchItem>  $items
     * @param  array<string, string>  $filter  the board's filter that shows them all
     * @return array{title: string, total: int, url: string, lines: list<array<string, mixed>>}|null
     */
    private function section(string $title, Collection $items, array $filter, bool $detailed = false): ?array
    {
        if ($items->isEmpty()) {
            return null;
        }

        // The questions of one page are one line, as on the board.
        [$questions, $single] = $items->partition(fn (WatchItem $item): bool => $item->isQuestion());

        $lines = [
            ...$single->map(fn (WatchItem $item): array => $this->line($item, $detailed))->values()->all(),
            ...$questions->groupBy('documentation_page_id')->map(fn (Collection $list): array => $list->count() === 1
                ? $this->line($list->first(), $detailed)
                : $this->blank([
                    'title'  => $list->count() . ' perguntas em aberto',
                    'where'  => $this->where($list->first()),
                    'source' => $list->first()->sourceUrl(),
                    'url'    => route('watch.index', ['filter' => ['notebook' => $list->first()->page->notebook_id]]),
                ]))->values()->all(),
        ];

        return ['title' => $title, 'total' => count($lines), 'url' => route('watch.index', array_filter(['filter' => $filter])), 'lines' => array_slice($lines, 0, self::LIMIT)];
    }

    /** @return array<string, mixed> */
    private function line(WatchItem $item, bool $detailed): array
    {
        $quotes = fn (?array $texts): array => $detailed ? array_map(fn (string $text): string => MailQuote::of($text), array_slice($texts ?? [], 0, 3)) : [];

        return $this->blank([
            'id'        => $item->getKey(),
            'title'     => $item->title,
            'url'       => route('watch.show', $item),
            'where'     => $this->where($item),
            'source'    => $item->sourceUrl(),
            'due'       => $item->due_at === null ? null : $item->dueLabel() . ' · ' . $item->dueDistance(),
            'overdue'   => $item->isOverdue(),
            'owners'    => $item->owners->pluck('name')->join(', ', ' e ') ?: null,
            'ownerless' => $item->owners->isEmpty() && in_array($item->kind, WatchKind::extractable(), true) ? $item->missing()[0] : null,
            'quote'     => $detailed && filled($item->evidence) ? MailQuote::of($item->evidence) : null,
            'impact'    => $quotes($item->impact),
            'steps'     => $quotes($item->instructions),
            'contacts'  => $quotes($item->contacts),
        ]);
    }

    /**
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private function blank(array $with): array
    {
        return [...['id' => null, 'where' => null, 'source' => null, 'due' => null, 'overdue' => false, 'owners' => null, 'ownerless' => null, 'quote' => null, 'impact' => [], 'steps' => [], 'contacts' => []], ...$with];
    }

    private function where(WatchItem $item): ?string
    {
        return $item->page === null ? null : "{$item->page->notebook->name} · {$item->page->title}";
    }

    /** @return array<string, array{label: string, count: int, before: ?int, url: string}> */
    private function numbers(): array
    {
        $before = WatchMail::query()->where('weekly', true)->latest('id')->first()?->numbers ?? [];
        $open = fn (): Builder => WatchItem::query()->onBoard()->open();
        $filter = fn (array $filter): string => route('watch.index', ['filter' => $filter]);

        return collect([
            'open'      => ['Em aberto', $open()->count(), route('watch.index')],
            'overdue'   => ['Vencidos', $open()->overdue()->count(), $filter(['due' => 'overdue'])],
            'ownerless' => ['Sem responsável', $open()->withoutOwner()->count(), $filter(['missing' => 'owner'])],
            'undated'   => ['Sem data', $open()->filter(['missing' => 'date'])->count(), $filter(['missing' => 'date'])],
            'done'      => ['Concluídos em 7 dias', WatchItem::query()->watched()->where('completed_at', '>=', now()->subDays(7))->count(), route('watch.index')],
        ])->map(fn (array $number, string $key): array => ['label' => $number[0], 'count' => $number[1], 'before' => $before[$key] ?? null, 'url' => $number[2]])->all();
    }

    /** @return list<array{text: string, url: string}> */
    private function review(): array
    {
        $on = fn (): Builder => WatchItem::query()->onBoard();
        $index = route('watch.index');

        return collect([
            [$on()->open()->where('board_column', WatchColumn::Triage)->count(), 'item na Triagem', 'itens na Triagem', $index],
            [$on()->open()->where('kind', WatchKind::ExposedCredential)->count(), 'página com credencial em texto aberto', 'páginas com credencial em texto aberto', route('watch.index', ['filter' => ['kind' => WatchKind::ExposedCredential->value]])],
            [$on()->open()->where('page_state', WatchPageState::Vanished)->count(), 'item cujo trecho sumiu da página', 'itens cujo trecho sumiu da página', $index],
            [$on()->where('page_state', WatchPageState::StillOpen)->count(), 'item concluído que a página ainda mostra em aberto', 'itens concluídos que a página ainda mostra em aberto', $index],
            [WatchItem::query()->watched()->whereNotNull('dismissed_by_rule_id')->where('created_at', '>=', now()->subDays(7))->count(), 'item novo que uma regra segurou', 'itens novos que as regras seguraram', route('watch.rules')],
            [WatchItem::query()->outside()->count(), 'item do painel fora do critério, para rever', 'itens do painel fora do critério, para rever', route('watch.outside')],
            [WatchItem::query()->setAside()->where('created_at', '>=', now()->subDays(7))->count(), 'item novo que ficou fora do critério', 'itens novos que ficaram fora do critério', route('watch.outside')],
            [WatchItem::query()->watched()->stale()->count(), 'item possivelmente antigo', 'itens possivelmente antigos', route('watch.stale')],
            [WatchPageScan::query()->whereNotNull('error')->whereHas('page.notebook', fn (Builder $q) => $q->where('watch_enabled', true))->count(), 'página que o iSol não conseguiu ler', 'páginas que o iSol não conseguiu ler', route('watch.notebooks')],
        ])->filter(fn (array $row): bool => $row[0] > 0)
            ->map(fn (array $row): array => ['text' => $row[0] . ' ' . ($row[0] === 1 ? $row[1] : $row[2]), 'url' => $row[3]])
            ->values()
            ->all();
    }

    /**
     * The most urgent one by name, and how many more.
     *
     * @param  Collection<int, WatchItem>  $urgent
     * @param  Collection<int, WatchItem>  $fresh
     */
    private function subject(Collection $urgent, Collection $fresh): string
    {
        $first = $urgent->first();

        if ($first === null) {
            return '[iSol] ' . ($fresh->count() === 1 ? 'Novo item: ' . Str::limit($fresh->first()->title, 80) : $fresh->count() . ' novos itens em aberto');
        }

        $rest = $urgent->count() + $fresh->count() - 1;
        $what = $first->kind === WatchKind::ExposedCredential
            ? 'Credencial em texto aberto: ' . Str::limit((string) $first->page?->title, 60)
            : Str::limit($first->title, 80) . ' ' . $this->when($first);

        return "[iSol] {$what}" . match ($rest) {
            0       => '',
            1       => ', e mais 1 item',
            default => ", e mais {$rest} itens",
        };
    }

    private function when(WatchItem $item): string
    {
        $distance = (string) $item->dueDistance();

        return str_starts_with($distance, 'venceu') ? $distance : "vence {$distance}";
    }

    /** Monday, for the reader. */
    public static function weekStart(): CarbonImmutable
    {
        return CarbonImmutable::now((string) config('app.display_timezone'))->startOfWeek(CarbonImmutable::MONDAY)->utc();
    }
}
