<?php

namespace App\Support\SplitFiscal;

/**
 * The Split Fiscal process map, read from `config/split_fiscal.php`: which
 * pipeline is which step of which process, and which system sends and which
 * receives. Nothing else in the code assumes a direction — correcting one is
 * an edit to that file.
 */
final class SplitFiscalFlows
{
    /**
     * @return array<string, array{key: string, name: string, description: string, steps: list<array{pipeline: string, kind: string, label: string, from: string, to: string, reference: list<string>, process: string}>}>
     */
    public static function processes(): array
    {
        $processes = [];

        foreach ((array) config('split_fiscal.processes') as $key => $process) {
            $processes[$key] = [
                'key'         => $key,
                'name'        => (string) $process['name'],
                'description' => (string) ($process['description'] ?? ''),
                'steps'       => array_map(fn (array $step) => [
                    'pipeline'  => (string) $step['pipeline'],
                    'kind'      => ($step['kind'] ?? 'ida') === 'retorno' ? 'retorno' : 'ida',
                    'label'     => (string) $step['label'],
                    'from'      => (string) $step['from'],
                    'to'        => (string) $step['to'],
                    'reference' => array_values(array_map('strval', (array) ($step['reference'] ?? []))),
                    'process'   => $key,
                ], array_values((array) $process['steps'])),
            ];
        }

        return $processes;
    }

    /** @return list<string> every pipeline, in process order */
    public static function pipelines(): array
    {
        return array_values(array_merge(...array_map(
            fn (array $process) => array_column($process['steps'], 'pipeline'),
            array_values(self::processes()),
        )));
    }

    /** @return array{pipeline: string, kind: string, label: string, from: string, to: string, reference: list<string>, process: string}|null */
    public static function step(string $pipeline): ?array
    {
        foreach (self::processes() as $process) {
            foreach ($process['steps'] as $step) {
                if ($step['pipeline'] === $pipeline) {
                    return $step;
                }
            }
        }

        return null;
    }

    /** @return list<string> the pipelines of one process */
    public static function pipelinesOf(string $process): array
    {
        return array_column(self::processes()[$process]['steps'] ?? [], 'pipeline');
    }

    /** @return array{name: string, phrase: string, logo: string} */
    public static function system(string $key): array
    {
        $system = config("split_fiscal.systems.{$key}");

        return is_array($system)
            ? ['name' => (string) $system['name'], 'phrase' => (string) ($system['phrase'] ?? $system['name']), 'logo' => (string) $system['logo']]
            : ['name' => $key, 'phrase' => $key, 'logo' => 'digibee'];
    }

    public static function processName(string $key): string
    {
        return self::processes()[$key]['name'] ?? $key;
    }
}
