<?php

namespace App\Support\SplitFiscal;

use App\Support\Digibee\Monitor\LogRedactor;

/**
 * Everything the dashboard stores about one execution, derived from its two
 * payloads: what is kept of them (opened, `xml` omitted, redacted) and what is
 * read off them (status code, outcome, the main message, the reference).
 *
 * One place, used twice: by the sync, on what Digibee answers, and by
 * `split-fiscal:rederive`, on what an older version of these rules already
 * stored — the sync only re-reads the last few minutes, so a rule that
 * improves would otherwise apply to new executions only. Rows written by the
 * first version kept a bare "6218" as their reference, no message, and the
 * NF-e XML (2026-12-02); re-deriving is what fixes rows like those.
 */
final class ExecutionReading
{
    public function __construct(private readonly LogRedactor $redactor) {}

    /**
     * @return array{status_code: ?int, outcome: string, reference: ?string, detail: ?string, request: ?string, response: ?string}
     */
    public function derive(string $pipeline, mixed $request, mixed $response, ?int $code = null): array
    {
        $step = SplitFiscalFlows::step($pipeline);
        $kind = $step['kind'] ?? 'ida';
        $request = $this->prepare($request);
        $response = $this->prepare($response);
        $code ??= ExecutionOutcome::code($response);
        $outcome = ExecutionOutcome::outcome($code, $response, $request, $kind);

        return [
            'status_code' => $code !== null && $code >= 0 && $code < 65536 ? $code : null,
            'outcome'     => $outcome->value,
            'reference'   => ExecutionOutcome::reference($request, $response, $step['reference'] ?? []),
            'detail'      => ExecutionOutcome::detail($outcome, $response, $request, $kind),
            'request'     => self::storedText($request),
            'response'    => self::storedText($response),
        ];
    }

    /**
     * A payload, opened (JSON in a string decoded, at every level), stripped of
     * what is never stored (`split_fiscal.omit_payload_keys`) and REDACTED —
     * before anything reads it, so the outcome, the message and the reference
     * come from exactly what the database will hold. `LogRedactor::json()`
     * redacts each string at its own level, then the whole. Running it over a
     * payload it already produced changes nothing.
     */
    private function prepare(mixed $payload): mixed
    {
        if ($payload === null || $payload === '') {
            return null;
        }

        $data = ExecutionOutcome::omit(ExecutionOutcome::open($payload), (array) config('split_fiscal.omit_payload_keys'));

        if (! is_array($data)) {
            return $this->redactor->redact(is_string($data) ? $data : (string) json_encode($data));
        }

        $json = $this->redactor->json($data, 0);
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
