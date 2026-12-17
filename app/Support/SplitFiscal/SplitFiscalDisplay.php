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

    /**
     * The time span one page of executions holds, oldest first —
     * "16/12 14:31:40 – 14:32:10", the date written once when both share it.
     * Where "Página N" was: a cursor page has no number, and the times say
     * more about where in the period the page is.
     *
     * @param  iterable<object{executed_at: CarbonInterface}>  $executions
     */
    public static function span(iterable $executions): ?string
    {
        $times = [];

        foreach ($executions as $execution) {
            $times[] = $execution->executed_at;
        }

        if ($times === []) {
            return null;
        }

        $oldest = min($times);
        $newest = max($times);
        $sameDay = self::local($oldest, 'Y-m-d') === self::local($newest, 'Y-m-d');

        return self::local($oldest, 'd/m H:i:s') . ' – ' . self::local($newest, $sameDay ? 'H:i:s' : 'd/m H:i:s');
    }

    public static function number(int $n): string
    {
        return number_format($n, 0, ',', '.');
    }

    /**
     * A stored (already redacted) payload, made readable: JSON pretty-printed,
     * a string holding JSON — a body inside the payload — opened up so it
     * reads as structure rather than one escaped line, and a string holding
     * XML lifted out below it, indented.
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
        $documents = [];

        if ($json) {
            $data = self::liftXml($data, '', $documents);
        }

        $text = $json
            ? (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            : (SapRfcReading::isXml($payload) ? self::indentXml($payload) : $payload);

        // An SOAP envelope inside the payload (SVL ⇄ ERP) reads as XML under
        // the JSON around it, indented again: it is stored without whitespace.
        foreach ($documents as $path => $xml) {
            $text .= "\n\n── {$path} ──\n" . self::indentXml($xml);
        }

        $truncated = mb_strlen($text) > self::PAYLOAD_LIMIT;

        return ['text' => $truncated ? mb_substr($text, 0, self::PAYLOAD_LIMIT) : $text, 'truncated' => $truncated, 'json' => $json];
    }

    /**
     * The XML strings of an opened payload, moved into `$documents` (keyed by
     * their path, `body`) and named in their place.
     *
     * @param  array<mixed>  $data
     * @param  array<string, string>  $documents
     * @return array<mixed>
     */
    private static function liftXml(array $data, string $path, array &$documents): array
    {
        foreach ($data as $key => $value) {
            $at = ltrim($path . '.' . $key, '.');

            if (SapRfcReading::isXml($value)) {
                $documents[$at] = $value;
                $data[$key] = '[XML abaixo]';
            } elseif (is_array($value)) {
                $data[$key] = self::liftXml($value, $at, $documents);
            }
        }

        return $data;
    }

    /** XML indented for reading; as it came when it does not parse. */
    private static function indentXml(string $xml): string
    {
        $document = new \DOMDocument;
        $document->preserveWhiteSpace = false;
        $document->formatOutput = true;

        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($xml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            return $xml;
        }

        $root = $document->documentElement;

        return $root === null ? $xml : (string) $document->saveXML($root);
    }
}
