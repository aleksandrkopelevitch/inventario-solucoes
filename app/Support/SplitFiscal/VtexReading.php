<?php

namespace App\Support\SplitFiscal;

use App\Enums\SplitFiscalOutcome;

/**
 * How the E-Commerce / VTEX board reads an answer (`reader` `vtex`). Its
 * pipelines were written one at a time and each answers in its own shape —
 * none of them with the `success` boolean `ExecutionOutcome` looks for — so
 * the shapes production answers with (2026-12-11) are read here first, and
 * anything else falls back to `ExecutionOutcome`:
 *
 * - a batch's counters, `{"total": 15, "success": 15, "failed": 0}`, at the top
 *   (evt-pedido-vtex-sap) or under a wrapper (`resumo`,
 *   api-integra-estoque-preco): any failure is an error, all through is a
 *   success, an empty batch says nothing;
 * - VTEX's `{"data": [], "updateCount": 1}` (stock, price): something updated;
 * - a step's `ok_codes`: a code that is an answer, not a failure — the
 *   customer lookup's 404 "Cliente não localizado";
 * - a step's `accepted_when`: the pattern of a webhook's acknowledgement on
 *   the answer's `message`/`mensagem` ("Recebido com Sucesso!").
 *
 * Never guessed green: an answer none of this recognises, and that
 * `ExecutionOutcome` cannot read either, is `Unknown`.
 */
final class VtexReading
{
    /**
     * @param  array{ok_codes?: list<int>, accepted_when?: ?string}|null  $step
     */
    public static function outcome(?int $code, mixed $response, mixed $request, ?array $step): SplitFiscalOutcome
    {
        if ($code !== null && in_array($code, $step['ok_codes'] ?? [], true)) {
            return SplitFiscalOutcome::Success;
        }

        if ($code !== null && $code >= 400) {
            return SplitFiscalOutcome::Error;
        }

        if (($counters = self::counters($response)) !== null) {
            return match (true) {
                $counters['failed'] > 0 => SplitFiscalOutcome::Error,
                $counters['total'] > 0  => SplitFiscalOutcome::Success,
                default                 => SplitFiscalOutcome::Unknown,
            };
        }

        if (is_array($response) && is_numeric($response['updateCount'] ?? null)) {
            return (int) $response['updateCount'] > 0 ? SplitFiscalOutcome::Success : SplitFiscalOutcome::Unknown;
        }

        $outcome = ExecutionOutcome::outcome($code, $response, $request, 'sincrona');

        if ($outcome === SplitFiscalOutcome::Unknown && self::accepted($response, $step['accepted_when'] ?? null)) {
            return SplitFiscalOutcome::Success;
        }

        return $outcome;
    }

    /**
     * A batch says how many of its items went through ("15 de 15 itens
     * processados", "2 de 15 itens com erro"); everything else explains itself
     * the way `ExecutionOutcome` reads it — the main message and its cause.
     */
    public static function detail(SplitFiscalOutcome $outcome, mixed $response, mixed $request): ?string
    {
        $message = ExecutionOutcome::detail($outcome, $response, $request, 'sincrona');
        $cause = self::plainCause($response);

        // api-atualiza-pedido-sap-vtex's cause is a list of plain strings
        // ("orderId: obrigatorio, …"), which `ExecutionOutcome` does not read.
        if ($cause !== null && ($message === null || ! str_contains($message, $cause))) {
            $message = mb_substr($message === null ? $cause : $message . ' — ' . $cause, 0, 255);
        }

        $counters = self::counters($response);

        if ($counters === null || $counters['total'] === 0) {
            return $message;
        }

        $summary = $counters['failed'] > 0
            ? "{$counters['failed']} de {$counters['total']} " . ($counters['total'] === 1 ? 'item' : 'itens') . ' com erro'
            : "{$counters['success']} de {$counters['total']} " . ($counters['total'] === 1 ? 'item processado' : 'itens processados');

        return $message === null ? $summary : mb_substr($summary . ' — ' . $message, 0, 255);
    }

    /**
     * The batch counters, at the top of the answer or one wrapper down.
     *
     * @return array{total: int, success: int, failed: int}|null
     */
    private static function counters(mixed $response, int $depth = 0): ?array
    {
        if (! is_array($response) || array_is_list($response) || $depth > 1) {
            return null;
        }

        $lower = array_change_key_case($response);

        if (is_numeric($lower['failed'] ?? null) && is_numeric($lower['total'] ?? null)) {
            return [
                'total'   => (int) $lower['total'],
                'success' => is_numeric($lower['success'] ?? null) ? (int) $lower['success'] : (int) $lower['total'] - (int) $lower['failed'],
                'failed'  => (int) $lower['failed'],
            ];
        }

        foreach ($lower as $value) {
            if (($found = self::counters($value, $depth + 1)) !== null) {
                return $found;
            }
        }

        return null;
    }

    /** The error block's `body` when it is a list of plain strings, joined. */
    private static function plainCause(mixed $response): ?string
    {
        $body = is_array($response) ? (array_change_key_case((array) ($response['error'] ?? []))['body'] ?? null) : null;

        if (! is_array($body) || ! array_is_list($body)) {
            return null;
        }

        $lines = array_values(array_filter(array_map(
            fn ($line) => is_string($line) ? trim($line, " \t\n->") : '',
            $body,
        )));

        return $lines === [] ? null : implode('; ', $lines);
    }

    private static function accepted(mixed $response, ?string $pattern): bool
    {
        if ($pattern === null || ! is_array($response)) {
            return false;
        }

        $lower = array_change_key_case($response);

        foreach (['message', 'mensagem'] as $key) {
            if (is_string($lower[$key] ?? null) && preg_match($pattern, $lower[$key]) === 1) {
                return true;
            }
        }

        return false;
    }
}
