<?php

namespace App\Services\Flowspec;

use App\Enums\FlowspecTarget;
use Illuminate\Support\Arr;

/**
 * Warnings about a flowSpec that is structurally valid but repeats a defect
 * the house has already paid for in a test run: a REST V2 that throws on a
 * status instead of letting a choice read it, a choice testing a status the
 * REST error output does not carry, a Throw Error whose `customError` will
 * not parse, an entry log that prints the trigger envelope (headers and the
 * caller's `apikey` in `absoluteURI`), JSLT functions that lie (`boolean()`)
 * or do not exist (`pad-left`), and so on.
 *
 * They came from the `digibee-flowspec` skill the team used in Claude Desktop
 * (its `validate_flowspec.py`), moved here on 2026-12-04 so every client
 * reading the MCP gets them. They are WARNINGS, never errors, on purpose:
 * DigibeeFlowspecValidator's errors were each measured against the 201
 * pipelines the tenant runs, and twice a rule written from generated
 * documents rejected pipelines that were already right (see its
 * OPTIONAL_TRACKS). These were learned from failures in test, not measured
 * against the estate, so they advise and the agent either fixes each one or
 * tells the person why it stays. What the validator already checks (aliases,
 * branch references, literal credentials, Double Braces scopes) is not
 * repeated here; nor is the skill's "maxRetry must be a number", which the
 * tenant's own pipelines contradict.
 *
 * It must never throw: it runs on every validation, on documents the
 * validator may be about to reject, so every value it reads from the document
 * goes through text() rather than a cast.
 */
class DigibeeFlowspecAdvisor
{
    private const SUBFLOW_CONNECTORS = ['block-execution-connector', 'do-while-connector', 'retry-connector', 'for-each-connector'];

    private const REST_REQUEST_PARAMS = ['url', 'headers', 'body', 'queryParams'];

    /** The trigger's own limit: a loop allowed to run longer is cut at 15 minutes anyway. */
    private const TRIGGER_TIMEOUT_LIMIT = 900000;

    /**
     * @param  array<string, mixed>  $document
     * @return list<string>
     */
    public function warnings(array $document, FlowspecTarget $target = FlowspecTarget::Clipboard): array
    {
        $spec = FlowspecDocument::from($document);
        $internal = $this->branchesInsideTracks($spec);
        $warnings = [];
        $putFields = [];
        $gets = [];
        $uniques = [];

        foreach ($spec->branches as $branch => $steps) {
            foreach ($steps as $index => $step) {
                $label = $this->label($step, (string) $branch);
                $name = $this->text($step['name'] ?? null);
                $params = is_array($step['params'] ?? null) ? $step['params'] : [];
                $next = $steps[$index + 1] ?? null;

                if ($name === 'rest-connector-v2') {
                    $this->rest($step, $params, $next, $label, $warnings);
                }

                if ($name === 'throw-error-connector') {
                    $this->throwError($params, $label, isset($internal[$branch]), $warnings);
                }

                if ($name === 'object-store-connector' && is_string($params['objectStore'] ?? null) && is_bool($params['unique'] ?? null)) {
                    $uniques[$params['objectStore']][] = $params['unique'];
                }

                if ($name === 'object-store-connector'
                    && in_array($params['operation'] ?? null, ['FIND', 'UPDATE', 'DELETE'], true)
                    && in_array($params['objectId'] ?? null, [null, ''], true)) {
                    $warnings[] = "{$label}: Object Store {$params['operation']} sem `objectId` — falha em execução com `Configuration parameter 'objectId' cannot be null`.";
                }

                if (in_array($name, self::SUBFLOW_CONNECTORS, true)) {
                    $this->subflow($spec, $name, $params, $label, $warnings);
                }

                if (($step['type'] ?? null) === 'session-management') {
                    $fields = array_values(array_filter((array) ($step['fields'] ?? []), is_string(...)));

                    if (($step['operation'] ?? null) === 'PUT') {
                        array_push($putFields, ...$fields);
                    } elseif (($step['operation'] ?? null) === 'GET') {
                        $gets[] = [$label, $fields];
                    }
                }

                if (($step['type'] ?? null) === 'capsule' && str_contains($name, 'add-item-to-session-array')) {
                    $warnings[] = "{$label}: a cápsula add-item-to-session-array relê e regrava o array inteiro a cada item — custo quadrático em loop; grave por página.";
                }

                $this->expressions($step, $params, $name, $label, $warnings);
            }
        }

        foreach ($uniques as $store => $values) {
            if (count(array_unique($values)) > 1) {
                $warnings[] = "Object Store \"{$store}\": `unique` diferente entre as operações — falha com `This object store already has an unique index and you are trying to set to: non-unique`; use o mesmo valor em todas.";
            }
        }

        foreach ($gets as [$label, $fields]) {
            $missing = array_values(array_diff($fields, $putFields));

            if ($missing !== []) {
                $warnings[] = "{$label}: Session GET de campo(s) que nenhum PUT deste fluxo grava: " . implode(', ', $missing) . '.';
            }
        }

        $this->entry($spec, $target, $warnings);

        return array_values(array_unique($warnings));
    }

    /**
     * @param  array<string, mixed>  $step
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $next
     * @param  list<string>  $warnings
     */
    private function rest(array $step, array $params, ?array $next, string $label, array &$warnings): void
    {
        if (($params['stopOnClientError'] ?? null) !== false || ($params['stopOnServerError'] ?? null) !== false) {
            $warnings[] = "{$label}: REST V2 com `stopOnClientError`/`stopOnServerError` diferente de false — o conector lança exceção no status e as branches de erro do Choice viram código morto.";
        }

        foreach (self::REST_REQUEST_PARAMS as $key) {
            if (preg_match('/\{\{\s*step\./', $this->text($params[$key] ?? null))) {
                $warnings[] = "{$label}: `{{ step.* }}` em `{$key}` — prefira `{{ message.* }}` reidratado por Session Management (o alias não resolve em todo conector).";
            }
        }

        if (($next['type'] ?? null) === 'choice') {
            foreach ((array) ($next['when'] ?? []) as $condition) {
                if ($this->testsStatusOutside2xx($this->text($condition['jsonPath'] ?? null))) {
                    $warnings[] = "{$label}: o Choice logo depois testa um status fora da faixa 2xx, mas a saída de ERRO do REST V2 traz `code`, não `status`. Normalize antes com um JSLT (`\"status\": if (.status != null) .status else .code`).";

                    break;
                }
            }
        }

        if ($next === null) {
            $warnings[] = "{$label}: REST V2 sem step seguinte para avaliar a resposta.";
        }

        if (str_contains($this->text($params['headers'] ?? null), 'x-www-form-urlencoded')) {
            if (($params['rawMode'] ?? null) !== true) {
                $warnings[] = "{$label}: form-urlencoded sem `rawMode: true` — o formato comprovado é rawMode com o body em string (`grant_type=client_credentials`).";
            } elseif (in_array($step['description'] ?? null, [null, ''], true)) {
                $warnings[] = "{$label}: o body em rawMode não aparece no editor da tela; registre-o na `description` do step.";
            }
        }

        if (($params['rawMode'] ?? null) === true && ! str_contains($this->text(Arr::get($next ?? [], 'params.jsltExpr')), 'from-json')) {
            $warnings[] = "{$label}: com `rawMode: true` a resposta chega como STRING em `body`; o step seguinte deveria ser um JSLT com `from-json(.body, fallback)`.";
        }
    }

    /**
     * Whether a Choice condition straight after a REST V2 can match a status
     * outside 2xx — the defect, since the REST error output carries `code`
     * and no `status`, so only a test confined to 2xx (which the success
     * output answers) works there. `== 200`, `>= 200 && < 300` and the
     * house's `>= 200 && <= 299` all are: each `||` alternative that names
     * `@.status` is read as the interval its comparisons allow. A mention
     * this cannot bound (`!=`, `=~`, `in`, a bare existence test) still
     * counts as the defect, as every non-canonical spelling did before.
     */
    private function testsStatusOutside2xx(string $jsonPath): bool
    {
        foreach (explode('||', $jsonPath) as $alternative) {
            $mentions = preg_match_all('/@\.status\b/', $alternative);
            preg_match_all('/@\.status\b\s*(==|>=|<=|>|<)\s*[\'"]?(\d+)/', $alternative, $comparisons, PREG_SET_ORDER);

            if ($mentions === 0) {
                continue;
            }

            if (count($comparisons) < $mentions) {
                return true;
            }

            [$low, $high] = [PHP_INT_MIN, PHP_INT_MAX];

            foreach ($comparisons as [, $operator, $number]) {
                $low = match ($operator) {
                    '==', '>=' => max($low, (int) $number),
                    '>'        => max($low, (int) $number + 1),
                    default    => $low,
                };
                $high = match ($operator) {
                    '==', '<=' => min($high, (int) $number),
                    '<'        => min($high, (int) $number - 1),
                    default    => $high,
                };
            }

            if ($low < 200 || $high > 299) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  list<string>  $warnings
     */
    private function throwError(array $params, string $label, bool $insideTrack, array &$warnings): void
    {
        if (($params['customErrorEnabled'] ?? null) !== true) {
            $warnings[] = "{$label}: Throw Error sem `customErrorEnabled: true` — o padrão da casa é um `customError` em JSON com `code` numérico.";

            return;
        }

        // `{{ message.$ }}` alone neutralizes to `null`, which parses: it is
        // the commonest real customError (it renders the object at runtime),
        // so only a parse FAILURE is reported, never a non-object.
        $decoded = json_decode($this->neutralized($this->text($params['customError'] ?? null)), true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            $warnings[] = "{$label}: `customError` não é JSON válido — a Digibee faz parse dele e falha com `Could not parse double braces parameter customError` (inclusive dentro de subfluxo).";

            return;
        }

        if (! $insideTrack && ! is_int(is_array($decoded) ? ($decoded['code'] ?? null) : null)) {
            $warnings[] = "{$label}: `customError` sem `code` numérico no topo (ex.: `{\"code\": 502, \"error\": {...}}`).";
        }
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  list<string>  $warnings
     */
    private function subflow(FlowspecDocument $spec, string $name, array $params, string $label, array &$warnings): void
    {
        $process = $spec->branches[$this->text($params['onProcess'] ?? null)] ?? [];

        if ($name === 'retry-connector' && array_filter($process, fn (array $step) => ($step['name'] ?? null) === 'rest-connector-v2') !== []) {
            $warnings[] = "{$label}: Retry Connector envolvendo REST V2 — em teste ele reexecutou num 404 sem respeitar a espera; use o retry nativo do REST (`retry`, `maxRetry`, `waitNextRetry`, `advanced: true`).";
        }

        if (in_array($name, ['retry-connector', 'do-while-connector'], true) && $process !== []) {
            $first = $process[0];

            if (! (($first['type'] ?? null) === 'session-management' && ($first['operation'] ?? null) === 'GET')) {
                $warnings[] = "{$label}: o primeiro step do onProcess não é um Session GET — cada tentativa/iteração deve reidratar o estado que vai usar.";
            }
        }

        if ($name === 'do-while-connector' && is_numeric($params['timeout'] ?? null) && (int) $params['timeout'] > self::TRIGGER_TIMEOUT_LIMIT) {
            $warnings[] = "{$label}: timeout do Do While acima de 900000 ms — o trigger encerra a execução em 15 min de qualquer jeito.";
        }
    }

    /**
     * @param  array<string, mixed>  $step
     * @param  array<string, mixed>  $params
     * @param  list<string>  $warnings
     */
    private function expressions(array $step, array $params, string $name, string $label, array &$warnings): void
    {
        $text = (string) json_encode($step, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $jslt = $this->text($params['jsltExpr'] ?? null);

        if (preg_match('/\{\{[^}]*isEmpty\(/', $text)) {
            $warnings[] = "{$label}: `isEmpty()` não é suportado em Double Braces; use `size() == 0` no JSLT ou jsonPath no Choice.";
        }

        // A JSLT name may contain `-` and `:`, which `\b` treats as a
        // boundary: `is-boolean(` (a real, correct function) would match.
        if (preg_match('/(?<![\w:-])boolean\s*\(/', $jslt)) {
            $warnings[] = "{$label}: `boolean()` no JSLT devolve true para qualquer string não vazia (`boolean(\"false\")` é true); compare com `== \"true\"`.";
        }

        if (preg_match('/(?<![\w:-])pad-(left|right)\s*\(/', $jslt)) {
            $warnings[] = "{$label}: `pad-left`/`pad-right` não existem no JSLT; use concatenação + slice.";
        }

        if (preg_match('/"\{\{\s*trigger\./', $jslt)) {
            $warnings[] = "{$label}: `{{ trigger.* }}` entre aspas no JSLT gera aspas duplicadas (`Encountered \"/\"`); use sem aspas.";
        }

        if (str_contains($text, 'useLegacySql') && ! str_contains($text, 'location')) {
            $warnings[] = "{$label}: consulta BigQuery sem `location` — o job falha ou nasce na região errada (os datasets da casa estão em `us-east1`).";
        }

        if ($name === 'log-connector' && preg_match('/^\s*\{\{[^}]*\}\}\s*$/', $this->text($params['message'] ?? null))) {
            $warnings[] = "{$label}: log só com Double Braces — se a expressão der null o conector falha; inclua texto literal.";
        }
    }

    /**
     * The entry branch of a pipeline published behind a trigger receives the
     * envelope (`body`, `headers`, `absoluteURI` with the caller's apikey), so
     * printing `message.$` there before anything extracted the request leaks
     * it, and a first JSLT that never reads `.body` works on the canvas and
     * answers 400 once deployed.
     *
     * @param  list<string>  $warnings
     */
    private function entry(FlowspecDocument $spec, FlowspecTarget $target, array &$warnings): void
    {
        foreach ($spec->branches as $branch => $steps) {
            if (! $target->isRootBranch($branch)) {
                continue;
            }

            // Only the steps that still see the envelope: logs pass the
            // message through, and the first anything else replaces it.
            foreach ($steps as $step) {
                $label = $this->label($step, 'entrada');

                if (($step['name'] ?? null) === 'log-connector') {
                    if (str_contains($this->text(Arr::get($step, 'params.message')), 'message.$')) {
                        $warnings[] = "{$label}: log de `{{ message.$ }}` na entrada — publicada, a pipeline recebe o envelope do trigger com os headers e a apikey no `absoluteURI`; logue o que o primeiro JSLT extraiu.";
                    }

                    continue;
                }

                if (($step['name'] ?? null) === 'jslt-connector' && ! str_contains($this->text(Arr::get($step, 'params.jsltExpr')), '.body')) {
                    $warnings[] = "{$label}: o primeiro JSLT não lê `.body` — publicada, a pipeline recebe o payload em `message.body`; leia dos dois jeitos (`let req = if (is-object(.body)) .body else .`).";
                }

                break;
            }
        }
    }

    /**
     * Branches reachable from a track: a Throw there is caught by the
     * subflow's exception track, so it answers nobody directly and needs no
     * HTTP `code`.
     *
     * @return array<string, true>
     */
    private function branchesInsideTracks(FlowspecDocument $spec): array
    {
        $stack = array_values(array_filter($spec->branchNames(), fn (string $branch) => str_ends_with($branch, '-onProcessTrack')));
        $seen = [];

        while ($stack !== []) {
            $branch = array_pop($stack);

            if (isset($seen[$branch]) || ! isset($spec->branches[$branch])) {
                continue;
            }

            $seen[$branch] = true;

            foreach ($spec->branches[$branch] as $step) {
                if (($step['type'] ?? null) === 'choice') {
                    foreach ((array) ($step['when'] ?? []) as $condition) {
                        $stack[] = $this->text($condition['target'] ?? null);
                    }
                    $stack[] = $this->text($step['otherwise'] ?? null);
                }
            }
        }

        return $seen;
    }

    /** @param array<string, mixed> $step */
    private function label(array $step, string $where): string
    {
        return '"' . $this->text($step['stepName'] ?? $step['id'] ?? '?') . "\" ({$where})";
    }

    /**
     * A document value as text. An agent sometimes writes a string field as
     * JSON (`headers` or `customError` as an object): encoded, it is still
     * searched, where a cast raises "Array to string conversion", which the
     * request turns into an exception and the whole validation into an
     * internal error.
     */
    private function text(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            $value === null   => '',
            is_scalar($value) => (string) $value,
            default           => (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        };
    }

    /** Double Braces replaced by `null`, so the JSON around them can be parsed. */
    private function neutralized(string $text): string
    {
        return (string) preg_replace('/\{\{[^}]*\}\}/', 'null', $text);
    }
}
