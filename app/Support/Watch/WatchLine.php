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
     * @param  ?bool  $ticked  the checkbox of a list item; null when it has none
     */
    public function __construct(
        public int $number,
        public string $text,
        public array $cells = [],
        public ?bool $ticked = null,
    ) {}

    public function isRow(): bool
    {
        return $this->cells !== [];
    }
}
