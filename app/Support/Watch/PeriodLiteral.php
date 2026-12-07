<?php

namespace App\Support\Watch;

use App\Support\Fold;
use Carbon\CarbonImmutable;

/**
 * "A cada 6 meses", "semanalmente", "todo mês" — as the page writes it.
 *
 * Days and longer only. Something that happens every thirty minutes is a job a
 * machine runs, and a reminder about it would be noise.
 */
final readonly class PeriodLiteral
{
    private const NUMBERS = [
        'um'   => 1, 'uma' => 1, 'dois' => 2, 'duas' => 2, 'tres' => 3, 'quatro' => 4, 'cinco' => 5, 'seis' => 6,
        'sete' => 7, 'oito' => 8, 'nove' => 9, 'dez' => 10, 'doze' => 12, 'quinze' => 15, 'trinta' => 30,
    ];

    /** Folded stem → [every, unit]. */
    private const WORDS = [
        'diari'     => [1, 'day'],
        'semanal'   => [1, 'week'],
        'quinzenal' => [15, 'day'],
        'mensal'    => [1, 'month'],
        'bimestr'   => [2, 'month'],
        'trimestr'  => [3, 'month'],
        'semestr'   => [6, 'month'],
        'anual'     => [1, 'year'],
    ];

    /** @param 'day'|'week'|'month'|'year' $unit */
    private function __construct(
        public int $every,
        public string $unit,
    ) {}

    /** A period already parsed once, back from where it was stored. */
    public static function of(int $every, string $unit): self
    {
        return new self($every, $unit);
    }

    public function after(CarbonImmutable $date): CarbonImmutable
    {
        return match ($this->unit) {
            'day'   => $date->addDays($this->every),
            'week'  => $date->addWeeks($this->every),
            'month' => $date->addMonthsNoOverflow($this->every),
            'year'  => $date->addYearsNoOverflow($this->every),
        };
    }

    public static function parse(string $literal): ?self
    {
        $text = Fold::text($literal);

        if (preg_match('/\ba cada\s+(?:(\d{1,3}|' . implode('|', array_keys(self::NUMBERS)) . ')\s+)?(dia|semana|mes|ano)(?:es|s)?\b/', $text, $m) === 1) {
            $every = $m[1] === '' ? 1 : (self::NUMBERS[$m[1]] ?? (int) $m[1]);

            return $every > 0 ? new self($every, self::unit($m[2])) : null;
        }

        if (preg_match('/\btod[oa]s?\s+(?:os\s+|as\s+|o\s+|a\s+)?(dia|semana|mes|ano|segunda|terca|quarta|quinta|sexta)/', $text, $m) === 1) {
            return new self(1, self::unit($m[1]));
        }

        foreach (self::WORDS as $stem => [$every, $unit]) {
            if (preg_match('/\b' . $stem . '/', $text) === 1) {
                return new self($every, $unit);
            }
        }

        return null;
    }

    public function label(): string
    {
        $names = ['day' => ['dia', 'dias'], 'week' => ['semana', 'semanas'], 'month' => ['mês', 'meses'], 'year' => ['ano', 'anos']];

        return 'a cada ' . ($this->every === 1 ? '' : $this->every . ' ') . $names[$this->unit][$this->every === 1 ? 0 : 1];
    }

    private static function unit(string $word): string
    {
        return match ($word) {
            'dia'   => 'day',
            'mes'   => 'month',
            'ano'   => 'year',
            default => 'week',
        };
    }
}
