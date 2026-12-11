<?php

namespace App\Support\SplitFiscal;

use App\Enums\DigibeeBoard;

/**
 * A board's process map, read from its configuration file
 * (`config/split_fiscal.php`, `config/svl_erp.php`, `config/vtex.php`): which pipeline is which
 * step of which process, and which system sends and which receives. Nothing
 * else in the code assumes a direction — correcting one is an edit to that
 * file.
 *
 * A step's `kind`: `ida` (Split Fiscal's way out, answered with a queueing
 * ACK), `retorno` (its way back, whose REQUEST carries the result) or
 * `sincrona` (one call whose answer is the result — every SVL ⇄ ERP step).
 */
final class SplitFiscalFlows
{
    public const KINDS = ['ida', 'retorno', 'sincrona'];

    /**
     * @return array<string, array{key: string, name: string, description: string, steps: list<array{pipeline: string, kind: string, label: string, from: string, to: string, reference: list<string>, process: string, ok_codes: list<int>, accepted_when: ?string}>}>
     */
    public static function processes(DigibeeBoard $board): array
    {
        $processes = [];

        foreach ((array) $board->config('processes') as $key => $process) {
            $processes[$key] = [
                'key'         => $key,
                'name'        => (string) $process['name'],
                'description' => (string) ($process['description'] ?? ''),
                'steps'       => array_map(fn (array $step) => [
                    'pipeline'  => (string) $step['pipeline'],
                    'kind'      => in_array($step['kind'] ?? 'ida', self::KINDS, true) ? $step['kind'] ?? 'ida' : 'ida',
                    'label'     => (string) $step['label'],
                    'from'      => (string) $step['from'],
                    'to'        => (string) $step['to'],
                    'reference' => array_values(array_map('strval', (array) ($step['reference'] ?? []))),
                    'process'   => $key,
                    // The VTEX board's reader (VtexReading): codes that are an
                    // answer, and the pattern of a webhook's acknowledgement.
                    'ok_codes'      => array_values(array_map('intval', (array) ($step['ok_codes'] ?? []))),
                    'accepted_when' => isset($step['accepted_when']) ? (string) $step['accepted_when'] : null,
                ], array_values((array) $process['steps'])),
            ];
        }

        return $processes;
    }

    /** @return list<string> every pipeline of the board, in process order */
    public static function pipelines(DigibeeBoard $board): array
    {
        return array_values(array_merge([], ...array_map(
            fn (array $process) => array_column($process['steps'], 'pipeline'),
            array_values(self::processes($board)),
        )));
    }

    /** @return array{pipeline: string, kind: string, label: string, from: string, to: string, reference: list<string>, process: string, ok_codes: list<int>, accepted_when: ?string}|null */
    public static function step(DigibeeBoard $board, string $pipeline): ?array
    {
        foreach (self::processes($board) as $process) {
            foreach ($process['steps'] as $step) {
                if ($step['pipeline'] === $pipeline) {
                    return $step;
                }
            }
        }

        return null;
    }

    /** The board a pipeline belongs to — a pipeline is on one board only. */
    public static function boardOf(string $pipeline): ?DigibeeBoard
    {
        foreach (DigibeeBoard::cases() as $board) {
            if (in_array($pipeline, self::pipelines($board), true)) {
                return $board;
            }
        }

        return null;
    }

    /** @return list<string> the pipelines of one process */
    public static function pipelinesOf(DigibeeBoard $board, string $process): array
    {
        return array_column(self::processes($board)[$process]['steps'] ?? [], 'pipeline');
    }

    /** @return list<string> the systems, left to right */
    public static function systemKeys(DigibeeBoard $board): array
    {
        return array_keys((array) $board->config('systems'));
    }

    /**
     * A system by key: one on the strip, one a routed call reaches
     * (`destinations`), or one a single step reaches off the strip
     * (`extra_systems`: the VTEX board's BigQuery).
     *
     * @return array{name: string, phrase: string, logo: string}
     */
    public static function system(DigibeeBoard $board, string $key): array
    {
        $system = $board->config("systems.{$key}") ?? $board->config("destinations.systems.{$key}") ?? $board->config("extra_systems.{$key}");

        return is_array($system)
            ? ['name' => (string) $system['name'], 'phrase' => (string) ($system['phrase'] ?? $system['name']), 'logo' => (string) $system['logo']]
            : ['name' => $key, 'phrase' => $key, 'logo' => 'digibee'];
    }

    /**
     * The systems one call may really reach, when the board routes it
     * (`destinations`: SVL ⇄ ERP's SAP and Viasoft); empty when it does not.
     *
     * @return array<string, array{name: string, phrase: string, logo: string, detail: string}>
     */
    public static function destinations(DigibeeBoard $board): array
    {
        return array_map(fn (array $system) => [
            'name'   => (string) $system['name'],
            'phrase' => (string) ($system['phrase'] ?? $system['name']),
            'logo'   => (string) $system['logo'],
            'detail' => (string) ($system['detail'] ?? ''),
        ], (array) $board->config('destinations.systems', []));
    }

    /**
     * Which of those served one execution, from its request's fields: the
     * first rule whose `below` the routing field's number is under, or the
     * rule without one. Null without routing, or without a number to route by.
     *
     * @param  array<string, string>  $fields
     */
    public static function destinationOf(DigibeeBoard $board, array $fields): ?string
    {
        $field = $board->config('destinations.field');
        $value = is_string($field) ? trim($fields[$field] ?? '') : '';

        if ($value === '' || ! ctype_digit($value)) {
            return null;
        }

        foreach ((array) $board->config('destinations.rules', []) as $rule) {
            if (! isset($rule['below']) || (int) $value < (int) $rule['below']) {
                return (string) $rule['system'];
            }
        }

        return null;
    }

    public static function processName(DigibeeBoard $board, string $key): string
    {
        return self::processes($board)[$key]['name'] ?? $key;
    }
}
