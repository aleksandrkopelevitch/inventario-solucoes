<?php

namespace App\Support\SplitFiscal;

use App\Enums\SplitFiscalOutcome;

/**
 * How a board whose `reader` is `sap-rfc` (SVL ⇄ ERP) reads an execution: the
 * SVL's SAP.Api POSTs a SOAP envelope (`{"body": "<soapenv:Envelope>…"}`) and
 * the pipeline answers the RFC's envelope (`{"code": 200, "body": "<soap:
 * Envelope>…<ZFL_X.Response>…"}`), from the SAP CPI or, converted, from
 * Viasoft. Production shapes, 2026-12-10:
 *
 * - accepted: `<E_ERROR></E_ERROR><E_RESULTADO>OK</E_RESULTADO>` (and, for an
 *   order, `<E_VBELN>1926223477</E_VBELN>`);
 * - refused: `<E_ERROR>Material 000000000005048067 com estoque menor ou igual
 *   0</E_ERROR><E_RESULTADO>NOK</E_RESULTADO>`, the materials listed in
 *   `<E_T_MATNR_ERRO><item>…</item></E_T_MATNR_ERRO>` and `<E_VBELN>""</E_VBELN>`.
 *
 * A refusal is an HTTP 200, so the code alone would paint it green. An answer
 * that is not an RFC envelope at all (a Digibee error in JSON) is read by
 * `ExecutionOutcome`, like any other board's.
 */
final class SapRfcReading
{
    /**
     * Every leaf element of every XML string in a payload, by local name
     * (namespace prefix dropped): its first non-empty value. `""` — how the
     * Viasoft conversion writes an empty order number — counts as empty.
     *
     * @return array<string, string>
     */
    public static function fields(mixed $payload): array
    {
        $fields = [];

        foreach (self::xmlStrings($payload) as $xml) {
            preg_match_all('/<(?:[\w.-]+:)?([A-Za-z_][\w.-]*)(?:\s[^>]*)?>([^<]*)<\//', $xml, $matches, PREG_SET_ORDER);

            foreach ($matches as [, $name, $value]) {
                $value = trim(html_entity_decode($value, ENT_QUOTES | ENT_XML1), " \t\n\r\0\x0B\"");

                if ($value !== '' && ! isset($fields[$name])) {
                    $fields[$name] = $value;
                }
            }
        }

        return $fields;
    }

    public static function isEnvelope(mixed $response): bool
    {
        return preg_match('/<(?:[\w.-]+:)?(?:E_RESULTADO|E_ERROR|Fault)\b/', implode("\n", self::xmlStrings($response))) === 1;
    }

    public static function outcome(?int $code, mixed $response): SplitFiscalOutcome
    {
        if (! self::isEnvelope($response)) {
            return ExecutionOutcome::outcome($code, $response);
        }

        $fields = self::fields($response);
        $result = strtoupper($fields['E_RESULTADO'] ?? '');

        return match (true) {
            $code !== null && $code >= 400,
            isset($fields['faultstring']),
            isset($fields['E_ERROR']),
            $result !== '' && $result !== 'OK',
            self::materials($response) !== [] => SplitFiscalOutcome::Error,
            $result === 'OK'                  => SplitFiscalOutcome::Success,
            default                           => SplitFiscalOutcome::Unknown,
        };
    }

    /** The ERP's own words: `E_ERROR`, a SOAP fault, or the materials it refused. */
    public static function detail(SplitFiscalOutcome $outcome, mixed $response): ?string
    {
        if (! self::isEnvelope($response)) {
            return ExecutionOutcome::detail($outcome, $response);
        }

        $fields = self::fields($response);
        $message = $fields['E_ERROR'] ?? $fields['faultstring'] ?? null;

        if ($message !== null) {
            return mb_substr(trim((string) preg_replace('/\s+/', ' ', $message)), 0, 255);
        }

        $materials = self::materials($response);

        if ($materials !== []) {
            return mb_substr('Materiais recusados: ' . implode(', ', array_map(fn (string $m) => ltrim($m, '0') ?: '0', $materials)), 0, 255);
        }

        $result = strtoupper($fields['E_RESULTADO'] ?? '');

        return $outcome === SplitFiscalOutcome::Error && $result !== '' && $result !== 'OK'
            ? "O ERP recusou (E_RESULTADO {$result}) sem dizer o motivo."
            : null;
    }

    /**
     * A payload with its XML made storable: the configured elements' content
     * replaced (`omit`: the delivery address), others removed whole (`drop`:
     * the tables an answer echoes back), and the indentation between tags
     * taken out — the SAP.Api pads every envelope with hundreds of spaces.
     * `SplitFiscalDisplay::payload()` indents it again for reading.
     *
     * @param  list<string>  $omit
     * @param  list<string>  $drop
     */
    public static function trim(mixed $payload, array $omit = [], array $drop = []): mixed
    {
        if (is_array($payload)) {
            return array_map(fn ($value) => self::trim($value, $omit, $drop), $payload);
        }

        if (! self::isXml($payload)) {
            return $payload;
        }

        foreach ($drop as $name) {
            $payload = (string) preg_replace('/<((?:[\w.-]+:)?' . preg_quote($name, '/') . ')(?:\s[^>]*)?(?:\/>|>.*?<\/\1>)/s', '', $payload);
        }

        foreach ($omit as $name) {
            $payload = (string) preg_replace('/<((?:[\w.-]+:)?' . preg_quote($name, '/') . ')((?:\s[^>]*)?)>.*?<\/\1>/s', '<$1$2>[omitido]</$1>', $payload);
        }

        return trim((string) preg_replace('/>\s+</', '><', $payload));
    }

    public static function isXml(mixed $value): bool
    {
        return is_string($value) && str_starts_with(ltrim($value), '<');
    }

    /** @return list<string> the materials listed in `E_T_MATNR_ERRO` */
    private static function materials(mixed $response): array
    {
        $materials = [];

        foreach (self::xmlStrings($response) as $xml) {
            if (preg_match('/<(?:[\w.-]+:)?E_T_MATNR_ERRO(?:\s[^>]*)?>(.*?)<\/(?:[\w.-]+:)?E_T_MATNR_ERRO>/s', $xml, $block) === 1) {
                preg_match_all('/<(?:[\w.-]+:)?\w+(?:\s[^>]*)?>([^<]+)<\//', $block[1], $items);
                $materials = array_merge($materials, array_values(array_filter(array_map('trim', $items[1]))));
            }
        }

        return array_values(array_unique($materials));
    }

    /** @return list<string> */
    private static function xmlStrings(mixed $payload, int $depth = 0): array
    {
        if (self::isXml($payload)) {
            return [$payload];
        }

        if (! is_array($payload) || $depth > 4) {
            return [];
        }

        return array_merge([], ...array_map(fn ($value) => self::xmlStrings($value, $depth + 1), array_values($payload)));
    }
}
