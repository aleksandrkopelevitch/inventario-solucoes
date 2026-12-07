<?php

namespace App\Support\Watch;

/** One H1–H3 section of a page (or the text before the first heading). */
final class WatchSection
{
    /** @var list<WatchLine> */
    public array $lines = [];

    /**
     * Credentials written in clear text here, code blocks included: a hint for
     * each ("senha, 10 caracteres"). The values themselves are never kept.
     *
     * @var list<string>
     */
    public array $exposed = [];

    public function __construct(
        public readonly ?string $anchor,
        public readonly string $heading,
    ) {}

    public function chars(): int
    {
        return array_sum(array_map(fn (WatchLine $line): int => mb_strlen($line->text), $this->lines));
    }
}
