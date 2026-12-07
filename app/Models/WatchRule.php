<?php

namespace App\Models;

use App\Enums\WatchKind;
use App\Enums\WatchOrigin;
use App\Enums\WatchRuleScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * "Isso não é tarefa", taught by a person. Spec: docs-and-specs/proactive-watch.md §4.6.
 *
 * It covers one kind only, so what was taught about tasks never hides an expiration.
 */
class WatchRule extends Model
{
    /** Past this, a prompt is mostly exceptions. The narrowest scopes win. */
    public const MAX_PER_PAGE = 40;

    protected $fillable = ['text', 'kind', 'scope', 'notebook_id', 'documentation_page_id', 'example', 'counter_examples', 'source_item_id', 'created_by_id'];

    protected $attributes = ['counter_examples' => '[]'];

    protected function casts(): array
    {
        return [
            'kind'             => WatchKind::class,
            'scope'            => WatchRuleScope::class,
            'counter_examples' => 'array',
            'disabled_at'      => 'datetime',
        ];
    }

    /** @return BelongsTo<Notebook, $this> */
    public function notebook(): BelongsTo
    {
        return $this->belongsTo(Notebook::class);
    }

    /** @return BelongsTo<DocumentationPage, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(DocumentationPage::class, 'documentation_page_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /** What it keeps off the board. @return HasMany<WatchItem, $this> */
    public function held(): HasMany
    {
        return $this->hasMany(WatchItem::class, 'dismissed_by_rule_id')->latest('id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('disabled_at');
    }

    /** @return Collection<int, self> by id: the ones a reading of this page must know */
    public static function reaching(DocumentationPage $page): Collection
    {
        $order = [WatchRuleScope::Page->value => 0, WatchRuleScope::Notebook->value => 1, WatchRuleScope::All->value => 2];

        return self::query()->active()
            ->where(fn (Builder $q) => $q
                ->where('scope', WatchRuleScope::All)
                ->orWhere(fn (Builder $n) => $n->where('scope', WatchRuleScope::Notebook)->where('notebook_id', $page->notebook_id))
                ->orWhere(fn (Builder $p) => $p->where('scope', WatchRuleScope::Page)->where('documentation_page_id', $page->getKey())))
            ->latest('id')
            ->get()
            ->sortBy(fn (self $rule): int => $order[$rule->scope->value])
            ->take(self::MAX_PER_PAGE)
            ->keyBy('id');
    }

    /**
     * The open items a rule taught on `$item` could take away. One that a person
     * confirmed is out of its reach.
     *
     * @return Builder<WatchItem>
     */
    public static function candidates(WatchItem $item, WatchRuleScope $scope): Builder
    {
        return WatchItem::query()->watched()->open()
            ->whereKeyNot($item->getKey())
            ->where('origin', WatchOrigin::Extracted)
            ->where('kind', $item->kind)
            ->whereNull('confirmed_at')
            ->when($scope === WatchRuleScope::Page, fn (Builder $q) => $q->where('documentation_page_id', $item->documentation_page_id))
            ->when($scope === WatchRuleScope::Notebook, fn (Builder $q) => $q->whereHas('page', fn (Builder $p) => $p->where('notebook_id', $item->page->notebook_id)))
            ->with('page.notebook')
            ->orderBy('id');
    }

    /** Something it would have hidden and must not. */
    public function spare(WatchItem $item): void
    {
        $this->update(['counter_examples' => array_values(array_unique([...$this->counter_examples, (string) $item->evidence]))]);
    }

    /** Where it holds, in the words of the screen. */
    public function reach(): string
    {
        return match ($this->scope) {
            WatchRuleScope::Page     => $this->page === null ? 'Página removida' : "{$this->notebook->name} · {$this->page->title}",
            WatchRuleScope::Notebook => "Caderno {$this->notebook->name}",
            WatchRuleScope::All      => $this->scope->label(),
        };
    }
}
