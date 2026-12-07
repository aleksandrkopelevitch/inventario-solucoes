<?php

namespace App\Support\Watch;

/** A mail ready to be drawn: plain arrays, so it says tomorrow what it said when it was built. */
final readonly class Digest
{
    /**
     * @param  array<string, array{label: string, count: int, before: ?int, url: string}>  $numbers  weekly only
     * @param  list<array{title: string, total: int, url: string, lines: list<array<string, mixed>>}>  $sections
     * @param  list<array{text: string, url: string}>  $review  what waits for somebody to look
     * @param  array<int, string>  $alerts  item id → the deadline warning this mail gives
     */
    public function __construct(
        public bool $weekly,
        public string $subject,
        public array $numbers,
        public array $sections,
        public array $review,
        public array $alerts,
    ) {}
}
