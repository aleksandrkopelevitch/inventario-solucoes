<?php

namespace App\Mcp\Tools\Digibee;

use App\Enums\AccessModule;
use App\Enums\FlowspecTarget;
use App\Mcp\Actor;
use App\Mcp\InvalidToolArguments;
use App\Mcp\Tool;
use App\Mcp\ToolResult;
use App\Services\Flowspec\DigibeeFlowspecAdvisor;
use App\Services\Flowspec\DigibeeFlowspecNormalizer;
use App\Services\Flowspec\DigibeeFlowspecValidator;

/**
 * The flowSpec validator as a tool: normalize what is mechanical, then report
 * what is not. It is the same pair the Especialista's correction loop ran on
 * every generated document, so an agent writing a flowSpec outside iSol gets
 * the same checks — and, like there, the normalized document is what should
 * be delivered, since the fixes (fresh ids, positions, `step.` prefixes) are
 * applied to it.
 *
 * Beside the errors it returns WARNINGS (`DigibeeFlowspecAdvisor`): defects
 * the house paid for in test runs, which do not fail validation because they
 * were never measured against the tenant's pipelines. The agent fixes each
 * one or tells the person why it stays.
 *
 * Reads nothing and writes nothing: the document arrives in the call and
 * leaves in the answer.
 */
class ValidateDigibeeFlowspec implements Tool
{
    public function __construct(
        private readonly DigibeeFlowspecNormalizer $normalizer,
        private readonly DigibeeFlowspecValidator $validator,
        private readonly DigibeeFlowspecAdvisor $advisor,
    ) {}

    /**
     * Documentation, not Integrations: every account that reads the
     * documentation may write a flowSpec with its agent (the user's call,
     * 2026-12-03), and Integrations would also open the production log tools.
     */
    public function module(): ?AccessModule
    {
        return AccessModule::Documentation;
    }

    public function name(): string
    {
        return 'validate_digibee_flowspec';
    }

    public function title(): string
    {
        return 'Validar um flowSpec Digibee';
    }

    public function description(): string
    {
        return <<<'TXT'
        Valida um documento Digibee {"meta", "flowSpec"} com as regras de plataforma de
        get_digibee_flowspec_guide: branch de entrada única, ids, referências entre branches,
        choice, for-each, Double Braces, Object Store e credenciais literais. Antes de validar,
        conserta o que é mecânico (ids inválidos ou repetidos, posições ausentes, alias sem
        `step.`) e devolve o documento corrigido com a lista do que mudou — entregue o
        documento corrigido. Devolve também AVISOS: defeitos que a casa já viu em teste
        (REST que lança exceção no status, Choice testando status que a saída de erro do REST
        não tem, customError que não é JSON, log da entrada do trigger...). Aviso não reprova:
        corrija cada um ou explique à pessoa por que ele fica. NÃO checa os nomes dentro de `params` (use
        get_digibee_connector_reference para isso).

        "target": "clipboard" (padrão) para um documento que será colado no canvas;
        "platform" para um pipeline como a plataforma guarda (branch `start`, sem `meta`).
        TXT;
    }

    public function inputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                // An object in the schema (some clients refuse a property with no
                // type, or a union); a JSON string is still accepted in handle().
                'document' => [
                    'type'        => 'object',
                    'description' => 'O documento {"meta": {...}, "flowSpec": {...}}.',
                ],
                'target' => [
                    'type'        => 'string',
                    'enum'        => array_map(fn (FlowspecTarget $target) => $target->value, FlowspecTarget::cases()),
                    'description' => 'clipboard (padrão) ou platform.',
                ],
            ],
            'required' => ['document'],
        ];
    }

    public function handle(array $arguments, Actor $actor): ToolResult
    {
        $document = $arguments['document'] ?? null;

        if (is_string($document)) {
            $document = json_decode($document, true);

            if (! is_array($document)) {
                return ToolResult::failure('"document" não é um JSON válido: ' . json_last_error_msg() . '.');
            }
        }

        if (! is_array($document)) {
            throw new InvalidToolArguments('Informe o flowSpec em "document" (objeto ou texto JSON).');
        }

        $target = FlowspecTarget::tryFrom((string) ($arguments['target'] ?? 'clipboard'))
            ?? throw new InvalidToolArguments('"target" deve ser "clipboard" ou "platform".');

        $normalized = $this->normalizer->normalize($document, $target);
        $result = $this->validator->validate($normalized->document, $target);

        return ToolResult::json([
            'valid'    => $result->passes(),
            'target'   => $target->value,
            'errors'   => $result->errors,
            'warnings' => $this->advisor->warnings($normalized->document, $target),
            'fixes'    => $normalized->fixes,
            'document' => $normalized->fixes === [] ? null : $normalized->document,
            'note'     => $normalized->fixes === []
                ? 'Nenhuma correção automática foi necessária.'
                : 'O documento acima já tem as correções aplicadas: entregue ESTE.',
        ]);
    }
}
