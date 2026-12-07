<?php

namespace App\Support\Watch;

/**
 * One numbered line of a page as the model reads it: a sentence, a list item or
 * a whole table row. The number is how the model cites it.
 */
final readonly class WatchLine
{
    /**
     * @param  array<string, string>  $cells  header → text, for a table row; empty for prose
     */
    public function __construct(
        public int $number,
        public string $text,
        public array $cells = [],
    ) {}

    public function isRow(): bool
    {
        return $this->cells !== [];
    }
}
