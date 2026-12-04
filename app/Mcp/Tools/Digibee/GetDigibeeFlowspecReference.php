<?php

namespace App\Mcp\Tools\Digibee;

use App\Enums\AccessModule;
use App\Mcp\Actor;
use App\Mcp\Support\Arguments;
use App\Mcp\Tool;
use App\Mcp\ToolResult;
use App\Support\Digibee\FlowspecContextNotebook;

/**
 * One reference page from the context caderno's "Referências" section:
 * component templates, architecture patterns, BigQuery, the known-errors
 * table. The guide lists them; this serves one whole, so the material that
 * is only needed for some pipelines does not ride on every guide answer —
 * the split the `digibee-flowspec` skill had between SKILL.md and its
 * `references/` folder.
 */
class GetDigibeeFlowspecReference implements Tool
{
    public function __construct(private readonly FlowspecContextNotebook $context) {}

    /** Documentation, like the other context tools (see GetDigibeeFlowspecGuide). */
    public function module(): ?AccessModule
    {
        return AccessModule::Documentation;
    }

    public function name(): string
    {
        return 'get_digibee_flowspec_reference';
    }

    public function title(): string
    {
        return 'Referência para escrever um flowSpec Digibee';
    }

    public function description(): string
    {
        return <<<'TXT'
        Devolve uma página de referência da casa para escrever um pipeline Digibee: modelos
        JSON de componentes, padrões de arquitetura, BigQuery via REST, tabela de erros
        conhecidos (mensagem → causa → correção). Os nomes disponíveis estão na seção
        "Referências" de get_digibee_flowspec_guide. Leia a de componentes antes de usar um
        componente pela primeira vez; a de erros quando a pessoa colar um erro ou log.
        TXT;
    }

    public function inputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'reference' => ['type' => 'string', 'description' => 'O identificador (slug) ou o título da referência, como listado em get_digibee_flowspec_guide.'],
            ],
            'required' => ['reference'],
        ];
    }

    public function handle(array $arguments, Actor $actor): ToolResult
    {
        $wanted = (new Arguments($arguments))->required('reference');
        $page = $this->context->reference($wanted);

        if ($page === null) {
            $known = $this->context->references()->pluck('slug')->implode(', ');

            return ToolResult::failure("Referência \"{$wanted}\" não encontrada. Disponíveis: " . ($known === '' ? 'nenhuma.' : "{$known}."));
        }

        return ToolResult::document(['reference' => $page->slug, 'title' => $page->title], (string) $page->documentation);
    }
}
