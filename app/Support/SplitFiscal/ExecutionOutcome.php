<?php

namespace App\Support\SplitFiscal;

use App\Enums\SplitFiscalOutcome;

/**
 * What the dashboard reads off one execution record of the Executions route:
 * how it ended and which business document it was about.
 *
 * Both are read from payloads whose shape was not seen when this was written
 * (docs-and-specs/split-fiscal-dashboard.md §9), so both are deliberately
 * forgiving: an answer with no recognisable verdict is `Unknown`, never a
 * guessed success, and a reference that is not there is simply null.
 */
final class ExecutionOutcome
{
    /** Values a reference may not be: what the redactor leaves behind. */
    private const MASKED = '/^\[(?:redacted|email|cpf|cnpj|phone|redacted-jwt)\]$/';

    public static function outcome(?int $code, ?string $response): SplitFiscalOutcome
    {
        if ($code !== null) {
            return $code >= 400 ? SplitFiscalOutcome::Error : SplitFiscalOutcome::Success;
        }

        $data = self::decode($response);

        if (! is_array($data)) {
            return SplitFiscalOutcome::Unknown;
        }

        $lower = array_change_key_case($data);

        if (($lower['success'] ?? null) === false
            || in_array(strtolower((string) ($lower['status'] ?? '')), ['error', 'erro', 'failed', 'falha'], true)
            || ! empty($lower['error'] ?? null) || ! empty($lower['errors'] ?? null) || ! empty($lower['erro'] ?? null)) {
            return SplitFiscalOutcome::Error;
        }

        if (($lower['success'] ?? null) === true
            || in_array(strtolower((string) ($lower['status'] ?? '')), ['ok', 'success', 'sucesso'], true)) {
            return SplitFiscalOutcome::Success;
        }

        return SplitFiscalOutcome::Unknown;
    }

    /**
     * The first scalar under one of the configured keys, searched through the
     * request and then the response, nested JSON strings included.
     */
    public static function reference(?string $request, ?string $response): ?string
    {
        $keys = array_map('strtolower', (array) config('split_fiscal.reference_keys'));

        foreach ($keys as $key) {
            foreach ([$request, $response] as $payload) {
                $value = self::find(self::decode($payload), $key, 0);

                if ($value !== null) {
                    return mb_substr($value, 0, 120);
                }
            }
        }

        return null;
    }

    /**
     * A JSON payload, decoded — and decoded once more when it is JSON held in a
     * string, which is how the Executions route carries a body.
     */
    public static function decode(?string $payload): mixed
    {
        if ($payload === null || trim($payload) === '') {
            return null;
        }

        $data = json_decode($payload, true);

        if (is_string($data)) {
            $inner = json_decode($data, true);
            $data = $inner ?? $data;
        }

        return $data;
    }

    private static function find(mixed $data, string $key, int $depth): ?string
    {
        if ($depth > 6) {
            return null;
        }

        if (is_string($data) && str_starts_with(ltrim($data), '{')) {
            $data = json_decode($data, true);
        }

        if (! is_array($data)) {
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
            if (is_array($value) || is_string($value)) {
                $found = self::find($value, $key, $depth + 1);

                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }
}
