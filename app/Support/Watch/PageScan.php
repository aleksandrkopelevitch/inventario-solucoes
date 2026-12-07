<?php

namespace App\Support\Watch;

use App\Enums\WatchKind;
use App\Models\DocumentationPage;
use App\Support\Fold;
use Carbon\CarbonImmutable;

/** What one page's scan found. Nothing here is stored yet: the dry run prints it. */
final class PageScan
{
    /** @var list<WatchFinding> */
    public array $findings = [];

    /** @var list<array{title: string, reason: string}> */
    public array $rejections = [];

    /** @var list<string> titles of the project phases left out */
    public array $phases = [];

    /** @var list<WatchSection> the sections with clear-text credentials in them */
    public array $exposed = [];

    public int $closed = 0;

    public int $historical = 0;

    public int $sections = 0;

    public int $candidates = 0;

    public int $chars = 0;

    public int $calls = 0;

    public ?string $error = null;

    /** The latest date written on the page: how current its open tasks can be. */
    public ?CarbonImmutable $newestDate = null;

    public function __construct(public readonly DocumentationPage $page) {}

    /**
     * Whether an open item has probably been overtaken by events.
     *
     * Read from the dates on the page and not from `updated_at`, which says when
     * a page was imported or had a comma fixed. A page with no date at all gives
     * no reason to doubt it, unless its title says it was retired.
     */
    public function isStale(WatchFinding $finding): bool
    {
        if ($finding->kind === WatchKind::Task && $this->isRetired()) {
            return true;
        }

        $last = $finding->due?->at ?? ($finding->kind === WatchKind::Task ? $this->newestDate : null);

        return $last !== null && $last->lessThan(now()->subDays((int) config('watch.stale_after_days')));
    }

    /** "Integração Access One - [deprecated]": kept for reference, by its own title. */
    public function isRetired(): bool
    {
        return preg_match('/\b(deprecated|depreciad[oa]|obsolet[oa])\b/', Fold::text((string) $this->page->title)) === 1;
    }
}
