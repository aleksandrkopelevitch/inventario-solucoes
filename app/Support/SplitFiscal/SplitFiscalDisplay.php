<?php

namespace App\Support\SplitFiscal;

use Carbon\CarbonInterface;

/**
 * How the Split Fiscal dashboard writes a number, a time and a payload — kept
 * out of the Blade views, which only print what this returns.
 */
final class SplitFiscalDisplay
{
    /** Characters of one payload shown in the dialog before it is cut. */
    public const PAYLOAD_LIMIT = 200_000;

    public static function duration(?int $ms): string
    {
        return match (true) {
            $ms === null => '—',
            $ms < 1000   => $ms . ' ms',
            $ms < 60_000 => number_format($ms / 1000, 1, ',', '.') . ' s',
            default      => number_format($ms / 60_000, 1, ',', '.') . ' min',
        };
    }

    public static function ago(?CarbonInterface $at): string
    {
        return $at === null ? '—' : $at->locale('pt_BR')->diffForHumans(['parts' => 1]);
    }

    public static function local(?CarbonInterface $at, string $format = 'd/m H:i'): string
    {
        return $at === null ? '—' : $at->copy()->setTimezone((string) config('app.display_timezone'))->format($format);
    }

    public static function number(int $n): string
    {
        return number_format($n, 0, ',', '.');
    }

    /**
     * A stored (already redacted) payload, made readable: JSON pretty-printed,
     * and a string holding JSON — a body inside the payload — opened up so it
     * reads as structure rather than one escaped line.
     *
     * @return array{text: string, truncated: bool, json: bool}
     */
    public static function payload(?string $payload): array
    {
        if ($payload === null || $payload === '') {
            return ['text' => '', 'truncated' => false, 'json' => false];
        }

        $data = ExecutionOutcome::open($payload);
        $json = is_array($data);
        $text = $json
            ? (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            : $payload;

        $truncated = mb_strlen($text) > self::PAYLOAD_LIMIT;

        return ['text' => $truncated ? mb_substr($text, 0, self::PAYLOAD_LIMIT) : $text, 'truncated' => $truncated, 'json' => $json];
    }
}
