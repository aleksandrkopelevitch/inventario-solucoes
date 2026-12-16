<?php

namespace App\Support\SplitFiscal;

use App\Enums\DigibeeBoard;
use App\Support\Digibee\Monitor\LogRedactor;

/**
 * Everything a board stores about one execution, derived from its two
 * payloads: what is kept of them (opened, the configured keys omitted,
 * redacted) and what is read off them (status code, outcome, the main
 * message, the reference).
 *
 * One place, used twice: by the sync, on what Digibee answers, and by
 * `split-fiscal:rederive`, on what an older version of these rules already
 * stored — the sync only re-reads the last few minutes, so a rule that
 * improves would otherwise apply to new executions only. Rows written by the
 * first version kept a bare "6218" as their reference, no message, and the
 * NF-e XML (2026-12-02); re-deriving is what fixes rows like those.
 *
 * The board's `reader` says how the payloads speak: `promob` (Split Fiscal's
 * JSON contract, `ExecutionOutcome`), `sap-rfc` (SOAP envelopes,
 * `SapRfcReading`) or `vtex` (each VTEX pipeline's own answer, `VtexReading`).
 */
final class ExecutionReading
{
    /**
     * @return array{status_code: ?int, outcome: string, destination: ?string, reference: ?string, detail: ?string, request: ?string, response: ?string}
     */
    public function derive(DigibeeBoard $board, string $pipeline, mixed $request, mixed $response, ?int $code = null): array
    {
        $step = SplitFiscalFlows::step($board, $pipeline);
        $kind = $step['kind'] ?? 'ida';
        $rfc = $board->config('reader') === 'sap-rfc';

        $request = $this->prepare($board, $request, $rfc ? (array) $board->config('omit_xml_elements', []) : [], []);
        $response = $this->prepare($board, $response, [], $rfc ? (array) $board->config('drop_response_xml_elements', []) : []);
        $code ??= ExecutionOutcome::code($response);

        if ($rfc) {
            $outcome = SapRfcReading::outcome($code, $response);
            $detail = SapRfcReading::detail($outcome, $response);
            // One map, the request's fields first: a template mixes both sides
            // ("Pedido {PURCH_NO_C}" is sent, "ordem {E_VBELN}" answered).
            $fields = SapRfcReading::fields($request) + SapRfcReading::fields($response);
            $reference = ExecutionOutcome::reference($fields, null, $step['reference'] ?? []);
            // The store says which ERP answered; the answer does not.
            $destination = SplitFiscalFlows::destinationOf($board, SapRfcReading::fields($request));
        } elseif ($board->config('reader') === 'vtex') {
            $outcome = VtexReading::outcome($code, $response, $request, $step);
            $detail = VtexReading::detail($outcome, $response, $request);
            $reference = ExecutionOutcome::reference($request, $response, $step['reference'] ?? []);
            $destination = null;
        } else {
            $outcome = ExecutionOutcome::outcome($code, $response, $request, $kind);
            $detail = ExecutionOutcome::detail($outcome, $response, $request, $kind);
            $reference = ExecutionOutcome::reference($request, $response, $step['reference'] ?? []);
            $destination = null;
        }

        return [
            'status_code' => $code !== null && $code >= 0 && $code < 65536 ? $code : null,
            'outcome'     => $outcome->value,
            'destination' => $destination,
            'reference'   => $reference,
            'detail'      => $detail,
            'request'     => self::storedText($request),
            'response'    => self::storedText($response),
        ];
    }

    /**
     * A payload, opened (JSON in a string decoded, at every level), stripped of
     * what is never stored (the board's `omit_payload_keys`, and for an RFC
     * board the XML elements it names) and REDACTED — before anything reads
     * it, so the outcome, the message and the reference come from exactly what
     * the database will hold. `LogRedactor::json()` redacts each string at its
     * own level, then the whole. Running it over a payload it already produced
     * changes nothing.
     *
     * Credentials are masked on every board; personal data (CPF/CNPJ, e-mail,
     * phone) only on a shareable one, since its magic link serves what is
     * stored to people outside Leo. SVL ⇄ ERP and VTEX open to Leo accounts
     * only and keep it — the owner's call, 2026-12-16
     * (`ppr/progress/done/digibee-logs-personal-data.md`).
     *
     * @param  list<string>  $omitXml
     * @param  list<string>  $dropXml
     */
    private function prepare(DigibeeBoard $board, mixed $payload, array $omitXml, array $dropXml): mixed
    {
        if ($payload === null || $payload === '') {
            return null;
        }

        $data = ExecutionOutcome::omit(ExecutionOutcome::open($payload), (array) $board->config('omit_payload_keys', []));

        if ($omitXml !== [] || $dropXml !== []) {
            $data = SapRfcReading::trim($data, $omitXml, $dropXml);
        }

        $redactor = new LogRedactor(maskPersonalData: $board->shareable());

        if (! is_array($data)) {
            return $redactor->redact(is_string($data) ? $data : (string) json_encode($data));
        }

        $json = $redactor->json($data, 0);
        $redacted = json_decode($json, true);

        // A mask that broke the JSON keeps the redacted text rather than nothing.
        return is_array($redacted) ? $redacted : $json;
    }

    private static function storedText(mixed $payload): ?string
    {
        return match (true) {
            $payload === null   => null,
            is_string($payload) => $payload,
            default             => (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        };
    }
}
