<?php

namespace App\Support\Watch;

use App\Support\Fold;

/**
 * One numbered line of a page as the model reads it: a sentence, a list item or
 * a whole table row. The number is how the model cites it.
 */
final readonly class WatchLine
{
    /** Put before a ticked list item by PageReader, and not part of what it says. */
    public const DONE_PREFIX = '✅ Concluído: ';

    private const DATES = '~\d{4}-\d{2}-\d{2}|\d{1,2}/\d{1,2}/\d{2,4}|\d{1,2}/\d{4}|\d{1,2}\s+de\s+\p{L}+(\s+de\s+\d{4})?|\b\d{1,2}(:|h)\d{2}\b~u';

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

    /** The line as the same line is recognised again after an edit elsewhere. */
    public function hash(): string
    {
        return self::digest($this->text);
    }

    /**
     * The line without what an edit changes: its status, its owner and any date.
     * A renewed token or a concluded row is still the same item.
     */
    public function key(): ?string
    {
        $text = $this->cells === []
            ? $this->text
            : implode(' | ', array_filter($this->cells, fn (string $header): bool => ! self::isVolatile($header), ARRAY_FILTER_USE_KEY));

        $text = (string) preg_replace(self::DATES, '', Fold::text($text));

        // What is left has to say something: a row number names no row.
        return preg_match_all('/\p{L}/u', $text) >= 8 ? self::digest($text) : null;
    }

    /** Whether the line itself says the thing is done. */
    public function isClosed(): bool
    {
        if ($this->ticked !== null) {
            return $this->ticked;
        }

        foreach ($this->cells as $header => $cell) {
            if (preg_match('/^(status|situacao|estado)\b/', Fold::text($header)) === 1 && SourceStatus::isClosed($cell)) {
                return true;
            }
        }

        return false;
    }

    private static function isVolatile(string $header): bool
    {
        return preg_match('/\b(status|situacao|estado|responsav\w*|dono|owner|prazo|data|quando|observac\w*|obs|comentario\w*)\b|^#|^n[o.º]?$/', Fold::text($header)) === 1;
    }

    private static function digest(string $text): string
    {
        $text = Fold::text(str_starts_with($text, self::DONE_PREFIX) ? substr($text, strlen(self::DONE_PREFIX)) : $text);

        return hash('xxh128', trim((string) preg_replace('/\s+/u', ' ', $text)));
    }

    public function isRow(): bool
    {
        return $this->cells !== [];
    }
}
