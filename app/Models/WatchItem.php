<?php

namespace App\Models;

use App\Enums\WatchColumn;
use App\Enums\WatchDismissal;
use App\Enums\WatchEventType;
use App\Enums\WatchKind;
use App\Enums\WatchOrigin;
use App\Enums\WatchPageState;
use App\Enums\WatchRisk;
use App\Enums\WatchStatement;
use App\Support\Documentation\ReaderUrls;
use App\Support\Watch\DateLiteral;
use App\Support\Watch\PeriodLiteral;
use Carbon\CarbonImmutable;
use Database\Factories\WatchItemFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Something somebody has to do, on the "Acompanhamento" board.
 * Spec: docs-and-specs/proactive-watch.md §5.
 *
 * The page owns the facts and the board owns the work, so two writers touch a
 * row: ReconcilePage (evidence, `source_*`) and WatchBoard (column, owners,
 * labels, review). The columns of the second are not fillable, because each of
 * their changes is also a line of the history.
 */
class WatchItem extends Model
{
    /** @use HasFactory<WatchItemFactory> */
    use HasFactory;

    /** How long a concluded item stays in sight. */
    public const DONE_DAYS = 30;

    protected $fillable = [
        'kind', 'statement', 'risk', 'origin', 'title',
        'documentation_page_id', 'solution_id', 'section_anchor', 'section',
        'evidence', 'evidence_hashes', 'fingerprint', 'line_key',
        'impact', 'instructions', 'contacts', 'source_note', 'source_status', 'source_owner', 'source_names_someone',
        'due_at', 'due_precision', 'source_due_at', 'period_every', 'period_unit',
        'page_newest_at', 'page_retired',
    ];

    protected $attributes = [
        'page_state'           => 'in_sync',
        'source_names_someone' => false,
        'page_retired'         => false,
    ];

    protected function casts(): array
    {
        return [
            'kind'                 => WatchKind::class,
            'statement'            => WatchStatement::class,
            'risk'                 => WatchRisk::class,
            'origin'               => WatchOrigin::class,
            'board_column'         => WatchColumn::class,
            'page_state'           => WatchPageState::class,
            'dismissed_reason'     => WatchDismissal::class,
            'evidence_hashes'      => 'array',
            'impact'               => 'array',
            'instructions'         => 'array',
            'contacts'             => 'array',
            'source_names_someone' => 'boolean',
            'page_retired'         => 'boolean',
            'period_every'         => 'integer',
            'due_at'               => 'immutable_datetime',
            'source_due_at'        => 'immutable_datetime',
            'page_newest_at'       => 'immutable_datetime',
            'confirmed_at'         => 'datetime',
            'kept_at'              => 'datetime',
            'completed_at'         => 'datetime',
            'dismissed_at'         => 'datetime',
        ];
    }

    /** @return BelongsTo<DocumentationPage, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(DocumentationPage::class, 'documentation_page_id');
    }

    /** @return BelongsTo<Solution, $this> */
    public function solution(): BelongsTo
    {
        return $this->belongsTo(Solution::class);
    }

    /** @return BelongsToMany<Person, $this> */
    public function owners(): BelongsToMany
    {
        return $this->belongsToMany(Person::class, 'watch_item_person')->orderBy('name');
    }

    /** @return BelongsToMany<WatchLabel, $this> */
    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(WatchLabel::class, 'watch_item_label')->orderBy('name');
    }

    /** The rule keeping it off the board. @return BelongsTo<WatchRule, $this> */
    public function heldBy(): BelongsTo
    {
        return $this->belongsTo(WatchRule::class, 'dismissed_by_rule_id');
    }

    /** @return HasMany<WatchItemEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(WatchItemEvent::class)->latest('id');
    }

    /** The next time a routine or a renewal comes round. @return HasOne<self, $this> */
    public function nextCycle(): HasOne
    {
        return $this->hasOne(self::class, 'previous_item_id');
    }

    /** The same work written on other pages. @return HasMany<self, $this> */
    public function joined(): HasMany
    {
        return $this->hasMany(self::class, 'joined_to_id');
    }

    /** @return BelongsTo<self, $this> */
    public function joinedTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'joined_to_id');
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('completed_at')->whereNull('dismissed_at');
    }

    /** Leaves out what comes from a caderno an admin switched off, and what was joined to another card. */
    public function scopeWatched(Builder $query): void
    {
        $query->whereNull('joined_to_id')->where(fn (Builder $q) => $q
            ->whereNull('documentation_page_id')
            ->orWhereHas('page.notebook', fn (Builder $n) => $n->where('watch_enabled', true)));
    }

    /**
     * Probably overtaken by events (spec §3.3): asked of the dates each time,
     * since a page nobody edits still gets older. A person who touched the item
     * has already answered the question.
     */
    public function scopeStale(Builder $query): void
    {
        $cutoff = now()->subDays((int) config('watch.stale_after_days'));

        $query->open()
            ->where('origin', WatchOrigin::Extracted)
            ->whereNull('kept_at')
            ->where(fn (Builder $q) => $q
                ->where('due_at', '<', $cutoff)
                ->orWhere(fn (Builder $task) => $task
                    ->where('kind', WatchKind::Task)
                    ->where(fn (Builder $t) => $t
                        ->where('page_retired', true)
                        ->orWhere(fn (Builder $undated) => $undated->whereNull('due_at')->where('page_newest_at', '<', $cutoff)))));
    }

    /** What the columns show. A subquery and not a negation: `not (null < x)` drops the row. */
    public function scopeOnBoard(Builder $query): void
    {
        $query->watched()
            ->whereNull('dismissed_at')
            ->where(fn (Builder $q) => $q->whereNull('completed_at')->orWhere('completed_at', '>=', now()->subDays(self::DONE_DAYS)))
            ->whereNotIn('id', self::query()->stale()->select('id'));
    }

    /** On the board, untouched, and it would not enter today (WatchRisk): a person says whether it leaves. */
    public function scopeOutside(Builder $query): void
    {
        $query->onBoard()->open()
            ->where('origin', WatchOrigin::Extracted)
            ->whereNotNull('documentation_page_id')
            ->where('kind', WatchKind::Task)
            ->whereNull('kept_at')
            ->where(fn (Builder $q) => $q
                ->where('risk', WatchRisk::Internal)
                ->orWhere(fn (Builder $project) => $project->where('risk', WatchRisk::Project)->whereNull('due_at')));
    }

    /** Left out by the criterion, while the page still says it. */
    public function scopeSetAside(Builder $query): void
    {
        $query->watched()->where('dismissed_reason', WatchDismissal::OutOfScope)->where('page_state', '<>', WatchPageState::Vanished);
    }

    /** What the screen lists before its filters: the columns, or what was dismissed. @param array<string, mixed> $filters */
    public function scopeForState(Builder $query, array $filters): void
    {
        ($filters['state'] ?? null) === 'dismissed'
            ? $query->watched()->whereNotNull('dismissed_at')->where('dismissed_reason', '<>', WatchDismissal::OutOfScope)
            : $query->onBoard();
    }

    public function scopeOverdue(Builder $query): void
    {
        $query->open()->where('due_at', '<', self::today());
    }

    public function scopeWithoutOwner(Builder $query): void
    {
        $query->whereDoesntHave('owners')->where('kind', '<>', WatchKind::OwnerlessSolutions);
    }

    /** @param array<string, mixed> $filters */
    public function scopeFilter(Builder $query, array $filters): void
    {
        $query
            ->when($filters['search'] ?? null, fn (Builder $q, $term) => $q->where(fn (Builder $w) => $w
                ->whereFolded('title', $term)
                ->orWhereFolded('evidence', $term)
                ->orWhereHas('owners', fn (Builder $o) => $o->whereFolded('name', $term))
                ->orWhereHas('labels', fn (Builder $l) => $l->whereFolded('name', $term))
                ->orWhereHas('solution', fn (Builder $s) => $s->whereFolded('name', $term))
                ->orWhereHas('page', fn (Builder $p) => $p->whereFolded('title', $term)->orWhereHas('notebook', fn (Builder $n) => $n->whereFolded('name', $term)))))
            ->when($filters['kind'] ?? null, fn (Builder $q, $kind) => $q->where('kind', $kind))
            ->when($filters['notebook'] ?? null, fn (Builder $q, $id) => $q->whereHas('page', fn (Builder $p) => $p->where('notebook_id', $id)))
            ->when($filters['owner'] ?? null, fn (Builder $q, $id) => $q->whereHas('owners', fn (Builder $o) => $o->whereKey($id)))
            ->when($filters['label'] ?? null, fn (Builder $q, $id) => $q->whereHas('labels', fn (Builder $l) => $l->whereKey($id)))
            ->when($filters['missing'] ?? null, fn (Builder $q, $what) => match ($what) {
                'owner' => $q->open()->withoutOwner(),
                'date'  => $q->open()->whereNull('due_at')->whereIn('kind', WatchKind::extractable()),
                default => $q,
            })
            ->when($filters['due'] ?? null, fn (Builder $q, $horizon) => match ($horizon) {
                'overdue' => $q->overdue(),
                default   => $q->open()->whereBetween('due_at', [self::today(), self::today()->addDays((int) $horizon + 1)]),
            });
    }

    /**
     * Its place in its column: what nobody placed yet (the soonest first), then the
     * order people gave the rest. What is done goes by when, the latest first.
     *
     * @return list<int|bool>
     */
    public function boardOrder(): array
    {
        return $this->completed_at !== null
            ? [0, -$this->completed_at->getTimestamp(), false, 0, $this->id]
            : [(int) ($this->position !== null), (int) $this->position, $this->due_at === null, (int) $this->due_at?->getTimestamp(), $this->id];
    }

    public function isOpen(): bool
    {
        return $this->completed_at === null && $this->dismissed_at === null;
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->due_at !== null && $this->due_at->lessThan(self::today());
    }

    /** An open question nobody answers for yet: shown inside its page's checklist (spec §3.4). */
    public function isQuestion(): bool
    {
        return $this->statement === WatchStatement::OpenQuestion
            && $this->origin === WatchOrigin::Extracted
            && $this->documentation_page_id !== null
            && $this->due_at === null
            && $this->owners->isEmpty();
    }

    /** What the item lacks, in the board's words (spec §3.2). @return list<string> */
    public function missing(): array
    {
        if (! $this->isOpen() || ! in_array($this->kind, WatchKind::extractable(), true)) {
            return [];
        }

        return array_values(array_filter([
            match (true) {
                $this->owners->isNotEmpty() => null,
                $this->source_names_someone => 'Responsável a confirmar',
                default                     => 'Sem responsável',
            },
            $this->due_at === null ? 'Sem data' : null,
            $this->kind !== WatchKind::Task && blank($this->instructions) ? 'Sem procedimento' : null,
        ]));
    }

    public function dueLabel(): ?string
    {
        return $this->due_at === null ? null : DateLiteral::format($this->due_at, $this->due_precision);
    }

    /** "11 dias", "hoje", "há 3 dias", counted in calendar days of the reader's timezone. */
    public function dueDistance(): ?string
    {
        if ($this->due_at === null || ! $this->isOpen()) {
            return null;
        }

        $days = $this->daysLeft();

        return match (true) {
            $days === 0  => 'hoje',
            $days === 1  => 'amanhã',
            $days === -1 => 'venceu ontem',
            $days < 0    => 'venceu há ' . abs($days) . ' dias',
            default      => "em {$days} dias",
        };
    }

    public function daysLeft(): ?int
    {
        $zone = (string) config('app.display_timezone');

        return $this->due_at === null ? null : (int) now($zone)->startOfDay()->diffInDays($this->due_at->setTimezone($zone)->startOfDay(), false);
    }

    public function periodLabel(): ?string
    {
        return $this->period_every === null ? null : PeriodLiteral::of($this->period_every, $this->period_unit)->label();
    }

    /** Where today starts for the reader: what is due today is not overdue at 10 a.m. */
    private static function today(): CarbonImmutable
    {
        return CarbonImmutable::now((string) config('app.display_timezone'))->startOfDay()->utc();
    }

    /** The first moment to start on it, for a date that far away. */
    public static function startsAt(WatchKind $kind, CarbonImmutable $due): CarbonImmutable
    {
        return $due->subDays((int) (config("watch.lead_days.{$kind->value}")[0] ?? 0));
    }

    /** Where the page says it: the reader, or the editor when the caderno is not published. */
    public function sourceUrl(): ?string
    {
        if ($this->page === null) {
            return null;
        }

        $url = $this->page->notebook->isPublished()
            ? ReaderUrls::knowledgeBase($this->page->notebook)->page($this->page->slug)
            : route('notebooks.pages.edit', [$this->page->notebook, $this->page]);

        return $this->section_anchor === null ? $url : $url . '#' . rawurlencode($this->section_anchor);
    }

    public function log(WatchEventType $type, string $text, ?User $by = null): void
    {
        $this->events()->create(['type' => $type, 'text' => $text, 'user_id' => $by?->getKey()]);
    }
}
