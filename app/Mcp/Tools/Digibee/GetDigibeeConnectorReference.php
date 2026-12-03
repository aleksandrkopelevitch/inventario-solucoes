<?php

namespace App\Mcp\Tools\Digibee;

use App\Enums\AccessModule;
use App\Mcp\Actor;
use App\Mcp\InvalidToolArguments;
use App\Mcp\Support\Arguments;
use App\Mcp\Tool;
use App\Mcp\ToolResult;
use App\Support\Digibee\ConnectorReference;
use App\Support\Digibee\TenantVocabulary;

/**
 * What a connector's `params` look like, from both sources the Especialista
 * used to pair in its prompt: the platform docs' card (what a parameter MEANS)
 * and the tenant's own pipelines (what it is CALLED in JSON), plus the global
 * variables and account labels that exist in the tenant. See
 * `.claude/rules/digibee-knowledge-base.md` for why neither half alone is
 * enough.
 */
class GetDigibeeConnectorReference implements Tool
{
    /** Connectors per call: the cap is about the answer's size, not a policy. */
    public const MAX = 8;

    public function __construct(
        private readonly ConnectorReference $reference,
        private readonly TenantVocabulary $vocabulary,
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
        return 'get_digibee_connector_reference';
    }

    public function title(): string
    {
        return 'Referência de conectores Digibee';
    }

    public function description(): string
    {
        return <<<'TXT'
        Para cada conector Digibee pedido (pelo nome do catálogo, ex.: "rest-connector-v2",
        "object-store-connector"), devolve os parâmetros documentados pela Digibee e as
        chaves de `params` que as pipelines reais da Leo Madeiras usam, com exemplos — e a
        lista das variáveis globais e contas (accountLabel) que existem no tenant. Chame antes
        de escrever o `params` de qualquer step. Onde a documentação e os usos reais
        divergirem no nome de uma chave, valem os usos reais.
        TXT;
    }

    public function inputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'connectors' => [
                    'type'        => 'array',
                    'items'       => ['type' => 'string'],
                    'description' => 'Nomes de conectores do catálogo (até ' . self::MAX . ').',
                ],
            ],
            'required' => ['connectors'],
        ];
    }

    public function handle(array $arguments, Actor $actor): ToolResult
    {
        $connectors = array_slice(array_values(array_unique((new Arguments($arguments))->list('connectors'))), 0, self::MAX);

        if ($connectors === []) {
            throw new InvalidToolArguments('Informe ao menos um conector em "connectors".');
        }

        $sections = [];

        foreach ($connectors as $connector) {
            $card = $this->reference->card($connector);
            $usage = $this->vocabulary->toPrompt([$connector]);

            if ($card === null && $usage === '') {
                $sections[] = "## `{$connector}`\n\nSem referência: não há página da Digibee mapeada nem uso real deste conector. "
                    . 'Não invente o formato dos parâmetros dele; diga isso a quem pediu.';

                continue;
            }

            $sections[] = trim(($card?->toPrompt() ?? "## `{$connector}`\n\n(sem página da Digibee mapeada)") . "\n\n" . $usage);
        }

        $tenant = $this->vocabulary->referenceSection();

        return ToolResult::text(implode("\n\n---\n\n", $sections) . ($tenant === '' ? '' : "\n\n---\n\n{$tenant}"));
    }
}
