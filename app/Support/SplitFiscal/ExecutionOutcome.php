<?php

namespace App\Support\SplitFiscal;

use App\Enums\SplitFiscalOutcome;

/**
 * What the dashboard reads off one execution of a Split Fiscal pipeline: how
 * it ended, why (in the ERP's own words), and which document it was about.
 *
 * The shapes are the project's API contract ("Projeto Split • APIs de
 * Integração Fiscal", sections 4.4 and 5–8), checked against production logs
 * on 2026-12-02:
 *
 * - The way out (`ida`) answers the ERP's queueing ACK: `{"success": true,
 *   "message": …}` or, refused, `{"success": false, "message": …, "details":
 *   [{"message": …}]}` with HTTP 400. Business-rule refusals come back as a
 *   LIST instead: `[{"type": "Error", "area": "ERP", "message": "Geral: Título
 *   já está pago."}]`.
 * - A return (`retorno`, RF05) carries the ERP's PROCESSING result in its
 *   request (`success`, `message`); the SAP CPI's answer only says the result
 *   was delivered. Both have to have gone right for the step to be a success.
 *
 * An answer that says nothing either way is `Unknown`, never a guessed green.
 */
final class ExecutionOutcome
{
    /** Values a reference may not be built from: what the redactor leaves behind. */
    private const MASKED = '/^\[(?:redacted|email|cpf|cnpj|phone|redacted-jwt)\]$/';

    /** How deep a payload is opened: JSON held in a string, held in a string… */
    private const MAX_DEPTH = 6;

    /**
     * @param  mixed  $response  the pipeline's answer, opened by `open()`
     * @param  mixed  $request  what reached the pipeline, opened by `open()`
     */
    public static function outcome(?int $code, mixed $response, mixed $request = null, string $kind = 'ida'): SplitFiscalOutcome
    {
        $delivered = match (true) {
            $code !== null => $code >= 400 ? SplitFiscalOutcome::Error : SplitFiscalOutcome::Success,
            default        => self::verdict($response),
        };

        if ($kind !== 'retorno' || $delivered === SplitFiscalOutcome::Error) {
            return $delivered;
        }

        // A return: the ERP's own verdict on processing the queue, in the
        // request. A failed processing is an error even when delivering the
        // news of it to SAP went fine.
        return match (self::verdict($request)) {
            SplitFiscalOutcome::Error   => SplitFiscalOutcome::Error,
            SplitFiscalOutcome::Success => SplitFiscalOutcome::Success,
            default                     => $delivered,
        };
    }

    /**
     * The one line that explains an execution, success or not: the main
     * `message` the answer carries ("Payments processed successfully", "Unable
     * to process the received payment at this time."), with its `details`
     * after it when they add something. A return explains itself in its
     * REQUEST (RF05's `message`) — unless delivering it to SAP is what failed.
     */
    public static function detail(SplitFiscalOutcome $outcome, mixed $response, mixed $request = null, string $kind = 'ida'): ?string
    {
        if ($kind === 'retorno') {
            $deliveryFailed = $outcome === SplitFiscalOutcome::Error && self::verdict($request) !== SplitFiscalOutcome::Error;

            return $deliveryFailed
                ? self::message($response) ?? self::message($request)
                : self::message($request) ?? self::message($response);
        }

        return self::message($response);
    }

    /**
     * A detail with what makes it unique taken out — an access key, a note's
     * number-série — so "Error processing incoming invoice 3126…" from forty
     * notes counts as one error in the cards' "Principais erros".
     */
    public static function family(string $detail): string
    {
        return trim((string) preg_replace('/\d[\d.\-\/]{3,}\d/u', '…', $detail));
    }

    /**
     * The first template whose every `{field}` is found in the request (then
     * the response) — "NF 5600-98 · pedido 10".
     *
     * @param  list<string>  $templates
     */
    public static function reference(mixed $request, mixed $response, array $templates): ?string
    {
        foreach ($templates as $template) {
            foreach ([$request, $response] as $payload) {
                try {
                    $filled = self::fill($template, $payload);
                } catch (\UnexpectedValueException) {
                    continue; // a field of this template is missing here
                }

                if ($filled !== null) {
                    return mb_substr($filled, 0, 120);
                }
            }
        }

        return null;
    }

    /**
     * A payload as stored text, opened into structure: JSON decoded, and every
     * string that holds JSON (a body inside the payload) decoded too.
     */
    public static function open(mixed $payload, int $depth = 0): mixed
    {
        if ($depth > self::MAX_DEPTH) {
            return $payload;
        }

        if (is_string($payload)) {
            $trimmed = ltrim($payload);

            if ($trimmed === '' || ($trimmed[0] !== '{' && $trimmed[0] !== '[')) {
                return $payload;
            }

            $decoded = json_decode($payload, true);

            return is_array($decoded) ? self::open($decoded, $depth + 1) : $payload;
        }

        if (is_array($payload)) {
            return array_map(fn ($value) => self::open($value, $depth + 1), $payload);
        }

        return $payload;
    }

    /**
     * The configured keys' values replaced by a description of them — Split
     * Fiscal's NF-e XML carries a recipient's CPF and address as bare digits the redactor
     * cannot recognise, and the NFS-e is Base64.
     *
     * @param  list<string>  $keys
     */
    public static function omit(mixed $payload, array $keys): mixed
    {
        if (! is_array($payload) || $keys === []) {
            return $payload;
        }

        $keys = array_map('strtolower', $keys);

        foreach ($payload as $name => $value) {
            $named = is_string($name) && in_array(strtolower($name), $keys, true);

            // Already omitted by an earlier pass: re-deriving must change nothing.
            if ($named && is_string($value) && str_starts_with($value, '[omitido')) {
                continue;
            }

            if ($named && is_string($value) && $value !== '') {
                $payload[$name] = '[omitido: ' . number_format(mb_strlen($value), 0, ',', '.') . ' caracteres]';
            } elseif ($named && is_array($value) && $value !== []) {
                // A whole structure (SVL ⇄ ERP's HTTP `headers`): named, not described.
                $payload[$name] = '[omitido]';
            } elseif (is_array($value)) {
                $payload[$name] = self::omit($value, $keys);
            }
        }

        return $payload;
    }

    /**
     * The HTTP status an opened response carries — at its top, or in its
     * `error` block (`{"message": …, "error": {"code": 400, "body": …}}`, how
     * production answers) — when the Executions route's `code` is not where
     * `ExecutionCollector::statusCode()` looks for it.
     */
    public static function code(mixed $response, int $depth = 0): ?int
    {
        if (! is_array($response) || array_is_list($response) || $depth > 1) {
            return null;
        }

        $lower = array_change_key_case($response);

        foreach (['code', 'statuscode', 'status_code', 'httpstatus', 'status'] as $key) {
            $value = $lower[$key] ?? null;

            if ((is_int($value) || (is_string($value) && ctype_digit($value))) && (int) $value >= 100 && (int) $value <= 599) {
                return (int) $value;
            }
        }

        foreach (['error', 'errors', 'erro'] as $key) {
            if (($found = self::code($lower[$key] ?? null, $depth + 1)) !== null) {
                return $found;
            }
        }

        return null;
    }

    /** What an opened payload says about itself: `success`, a `status`, an error list. */
    private static function verdict(mixed $data, int $depth = 0): SplitFiscalOutcome
    {
        if (! is_array($data) || $depth > 4) {
            return SplitFiscalOutcome::Unknown;
        }

        // The ERP's business-rule refusal: a list of {type: "Error", message}.
        if (array_is_list($data)) {
            foreach ($data as $item) {
                if (is_array($item) && strcasecmp((string) ($item['type'] ?? ''), 'error') === 0) {
                    return SplitFiscalOutcome::Error;
                }
            }

            return SplitFiscalOutcome::Unknown;
        }

        $lower = array_change_key_case($data);

        if (($lower['success'] ?? null) === false
            || in_array(strtolower((string) ($lower['status'] ?? '')), ['error', 'erro', 'failed', 'falha'], true)
            || strtolower((string) ($lower['messagetype'] ?? '')) === 'error'
            || ! empty($lower['error'] ?? null) || ! empty($lower['errors'] ?? null) || ! empty($lower['erro'] ?? null)) {
            return SplitFiscalOutcome::Error;
        }

        if (($lower['success'] ?? null) === true
            || in_array(strtolower((string) ($lower['status'] ?? '')), ['ok', 'success', 'sucesso'], true)) {
            return SplitFiscalOutcome::Success;
        }

        // A wrapper whose content is the ERP's answer — under `body`, or under
        // whatever key the Executions route uses: every nested structure is
        // asked, the usual names first.
        foreach (self::nested($lower) as $inner) {
            $verdict = self::verdict($inner, $depth + 1);

            if ($verdict !== SplitFiscalOutcome::Unknown) {
                return $verdict;
            }
        }

        return SplitFiscalOutcome::Unknown;
    }

    /**
     * The main message an answer carries, then its CAUSE when the cause says
     * more: the ACK's `details` ("Error processing incoming invoice X. —
     * Validation failed: -- Xml: XML not informed.") or the pipeline's own
     * `error` block, whose `body` is the ERP's answer ("Erro na atualização do
     * pedido — Geral: Nota fiscal já importada! Nota: 6218-98", the shape
     * production answers with, 2026-12-02). Without a main message, the cause
     * alone; without either, whatever a wrapper holds.
     */
    private static function message(mixed $data, int $depth = 0): ?string
    {
        if ($depth > 4) {
            return null;
        }

        if (is_string($data)) {
            return self::clean($data);
        }

        if (! is_array($data)) {
            return null;
        }

        $messages = static fn (array $items) => array_values(array_filter(array_map(
            fn ($item) => is_array($item) && is_string($item['message'] ?? null) ? self::clean($item['message']) : null,
            $items,
        )));

        if (array_is_list($data)) {
            return self::join($messages($data));
        }

        $lower = array_change_key_case($data);
        $main = is_string($lower['message'] ?? null) ? self::clean($lower['message']) : null;
        $cause = is_array($lower['details'] ?? null) ? self::join($messages($lower['details'])) : null;

        // The generic message ("Erro na atualização do pedido") says THAT it
        // failed; the error block says WHY.
        foreach (['error', 'errors', 'erro'] as $key) {
            if ($cause === null && is_array($lower[$key] ?? null)) {
                $cause = self::message($lower[$key], $depth + 1);
            }
        }

        if ($main !== null && $cause !== null && ! str_contains($main, $cause) && ! str_contains($cause, $main)) {
            return mb_substr($main . ' — ' . $cause, 0, 255);
        }

        if (($main ?? $cause) !== null) {
            return $main ?? $cause;
        }

        // Wrapped: the ERP's answer under `body` — or under a key nobody wrote
        // down. The first version looked under four names only and showed no
        // message at all for "Geral: Nota fiscal já importada!" in production.
        foreach (self::nested($lower) as $inner) {
            if (($found = self::message($inner, $depth + 1)) !== null) {
                return $found;
            }
        }

        // A plain string under an error-ish key: {"error": "timeout"}.
        foreach (['error', 'erro', 'errormessage', 'mensagem'] as $key) {
            if (is_string($lower[$key] ?? null) && ($found = self::clean($lower[$key])) !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * The structures nested in a map, the usual wrapper names first — what
     * `verdict()` and `message()` look inside when the top says nothing.
     *
     * @param  array<string, mixed>  $lower  keys already lowercased
     * @return list<array<mixed>>
     */
    private static function nested(array $lower): array
    {
        $first = array_intersect_key($lower, array_flip(['body', 'data', 'response', 'error', 'erro', 'errors']));

        return array_values(array_filter($first + $lower, 'is_array'));
    }

    /** @param  list<string|null>  $messages */
    private static function join(array $messages): ?string
    {
        $messages = array_values(array_unique(array_filter($messages)));

        return $messages === [] ? null : mb_substr(implode(' · ', $messages), 0, 255);
    }

    /** "Validation failed: \r\n -- Xml: XML not informed. Severity: Error" → one readable line. */
    private static function clean(string $message): ?string
    {
        $message = preg_replace('/\s*Severity:\s*\w+\.?\s*$/i', '', $message);
        $message = trim((string) preg_replace('/\s+/', ' ', (string) $message));

        return $message === '' ? null : mb_substr($message, 0, 255);
    }

    private static function fill(string $template, mixed $payload): ?string
    {
        return preg_replace_callback('/\{(\w+)\}/', function (array $m) use ($payload) {
            $value = self::find($payload, strtolower($m[1]), 0);

            if ($value === null) {
                throw new \UnexpectedValueException;
            }

            return $value;
        }, $template);
    }

    /** The first non-empty, unmasked scalar under `$key` (lowercase), anywhere in an opened payload. */
    private static function find(mixed $data, string $key, int $depth): ?string
    {
        if ($depth > self::MAX_DEPTH || ! is_array($data)) {
            return null;
        }

        foreach ($data as $name => $value) {
            if (is_string($name) && strtolower($name) === $key && (is_string($value) || is_int($value))) {
                $value = trim((string) $value);

                if ($value !== '' && preg_match(self::MASKED, $value) !== 1) {
                    return $value;
                }
            }
        }

        foreach ($data as $value) {
            if (is_array($value) && ($found = self::find($value, $key, $depth + 1)) !== null) {
                return $found;
            }
        }

        return null;
    }
}
