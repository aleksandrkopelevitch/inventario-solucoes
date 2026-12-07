<?php

namespace App\Support\Watch;

use App\Models\DocumentationPage;

/** What one page's scan found. Nothing here is stored yet: the dry run prints it. */
final class PageScan
{
    /** @var list<WatchFinding> */
    public array $findings = [];

    /** @var list<array{title: string, reason: string}> */
    public array $rejections = [];

    /** @var list<WatchSection> the sections with clear-text credentials in them */
    public array $exposed = [];

    public int $closed = 0;

    public int $historical = 0;

    public int $sections = 0;

    public int $candidates = 0;

    public int $chars = 0;

    public int $calls = 0;

    public ?string $error = null;

    public function __construct(public readonly DocumentationPage $page) {}
}
