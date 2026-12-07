<?php

namespace App\Support\Watch;

use App\Support\Fold;
use Carbon\CarbonImmutable;

/**
 * A date exactly as a page writes it, turned into a moment by US.
 *
 * The model only points at the words. A date with no year ("até 18/12") is not
 * a date: guessing the year is inventing one.
 */
final readonly class DateLiteral
{
    private const MONTHS = [
        'jan' => 1, 'fev' => 2, 'mar' => 3, 'abr' => 4, 'mai' => 5, 'jun' => 6,
        'jul' => 7, 'ago' => 8, 'set' => 9, 'out' => 10, 'nov' => 11, 'dez' => 12,
    ];

    private const MONTH = '(jan(?:eiro)?|fev(?:ereiro)?|mar(?:co)?|abr(?:il)?|mai(?:o)?|jun(?:ho)?|jul(?:ho)?|ago(?:sto)?|set(?:embro)?|out(?:ubro)?|nov(?:embro)?|dez(?:embro)?)';

    private const TIME = '(?:(?:\s*(?:,|-|as|t)?\s*)(\d{1,2})(?::|h)(\d{2}))?';

    /** @param 'minute'|'day'|'month' $precision */
    private function __construct(
        public CarbonImmutable $at,
        public string $precision,
    ) {}

    public static function parse(string $literal): ?self
    {
        $text = Fold::text($literal);

        return match (true) {
            preg_match('/(?<!\d)(\d{4})-(\d{2})-(\d{2})' . self::TIME . '/', $text, $m) === 1                                          => self::day((int) $m[1], (int) $m[2], (int) $m[3], $m[4] ?? null, $m[5] ?? null),
            preg_match('~(?<![\d/.])(\d{1,2})[/.](\d{1,2})[/.](\d{4}|\d{2})(?!\d|\.\d)' . self::TIME . '~', $text, $m) === 1           => self::day(self::year($m[3]), (int) $m[2], (int) $m[1], $m[4] ?? null, $m[5] ?? null),
            preg_match('/(?<!\d)(\d{1,2})(?:o|º)?\s+de\s+' . self::MONTH . '\s+(?:de\s+)?(\d{4})' . self::TIME . '/', $text, $m) === 1 => self::day((int) $m[3], self::month($m[2]), (int) $m[1], $m[4] ?? null, $m[5] ?? null),
            preg_match('~\b' . self::MONTH . '\.?\s*(?:/|de)\s*(\d{4})~', $text, $m) === 1                                             => self::endOfMonth((int) $m[2], self::month($m[1])),
            preg_match('~(?<![\d/.])(\d{1,2})/(\d{4})(?!\d)~', $text, $m) === 1                                                        => self::endOfMonth((int) $m[2], (int) $m[1]),
            default                                                                                                                    => null,
        };
    }

    /** Whether `$text` holds a full date on or after `$since`. */
    public static function anySince(string $text, CarbonImmutable $since): bool
    {
        foreach (self::literals($text) as $literal) {
            if (self::parse($literal)?->at->greaterThanOrEqualTo($since)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The full dates written in `$text`, as written.
     *
     * @return list<string>
     */
    public static function literals(string $text): array
    {
        preg_match_all('~\d{4}-\d{2}-\d{2}|\d{1,2}/\d{1,2}/\d{2,4}|\d{1,2}\s+de\s+\p{L}+\s+de\s+\d{4}~u', $text, $matches);

        return $matches[0];
    }

    /**
     * The latest date written in `$text`, months included ("Crise - 03/2026").
     * Years outside 2000–2100 are data, not dates: SAP writes "never" as 9999.
     */
    public static function newest(string $text): ?CarbonImmutable
    {
        preg_match_all('~\d{4}-\d{2}-\d{2}|(?<![\d/])\d{1,2}/\d{1,2}/\d{2,4}(?!\d)|(?<![\d/])\d{1,2}/\d{4}(?!\d)|(?:\d{1,2}\s+de\s+)?' . self::MONTH . '\.?\s*(?:/|de)\s*\d{4}~', Fold::text($text), $matches);

        return collect($matches[0])
            ->map(fn (string $literal): ?CarbonImmutable => self::parse($literal)?->at)
            ->filter(fn (?CarbonImmutable $at): bool => $at !== null && $at->year >= 2000 && $at->year <= 2100)
            ->max();
    }

    /** As a reader in Brazil writes it. */
    public function label(): string
    {
        return self::format($this->at, $this->precision);
    }

    public static function format(CarbonImmutable $at, ?string $precision): string
    {
        return $at->setTimezone((string) config('app.display_timezone'))->format(match ($precision) {
            'minute' => 'd/m/Y H:i',
            'month'  => 'm/Y',
            default  => 'd/m/Y',
        });
    }

    private static function day(int $year, int $month, int $day, ?string $hour, ?string $minute): ?self
    {
        if (! checkdate($month, $day, $year)) {
            return null;
        }

        $timed = filled($hour) && (int) $hour < 24 && (int) $minute < 60;

        return new self(
            // A day with no time is due at the start of the working day.
            CarbonImmutable::create($year, $month, $day, $timed ? (int) $hour : 9, $timed ? (int) $minute : 0, 0, (string) config('app.display_timezone'))->utc(),
            $timed ? 'minute' : 'day',
        );
    }

    private static function endOfMonth(int $year, int $month): ?self
    {
        if ($month < 1 || $month > 12) {
            return null;
        }

        $last = CarbonImmutable::create($year, $month, 1, 9, 0, 0, (string) config('app.display_timezone'))->endOfMonth()->setTime(9, 0);

        return new self($last->utc(), 'month');
    }

    private static function year(string $digits): int
    {
        return strlen($digits) === 2 ? 2000 + (int) $digits : (int) $digits;
    }

    private static function month(string $name): int
    {
        return self::MONTHS[substr($name, 0, 3)];
    }
}
