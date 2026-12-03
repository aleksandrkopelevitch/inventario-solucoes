<?php

namespace App\Mcp\Tools\Digibee;

use App\Enums\AccessModule;
use App\Mcp\Actor;
use App\Mcp\Support\Arguments;
use App\Mcp\Tool;
use App\Mcp\ToolResult;
use App\Support\Digibee\FlowspecContextNotebook;

/**
 * One example pipeline from the context caderno: its description, tags,
 * connectors and the whole `{meta, flowSpec}` document, as the page holds it.
 */
class GetDigibeeFlowspecExample implements Tool
{
    public function __construct(private readonly FlowspecContextNotebook $context) {}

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
        return 'get_digibee_flowspec_example';
    }

    public function title(): string
    {
        return 'Exemplo de flowSpec Digibee';
    }

    public function description(): string
    {
        return <<<'TXT'
        Devolve um pipeline Digibee real da Leo Madeiras, usado como modelo: descrição, tags,
        conectores e o documento {"meta", "flowSpec"} inteiro. Os nomes disponíveis estão na
        seção "Exemplos" de get_digibee_flowspec_guide. Copie o estilo, nunca os ids.
        TXT;
    }

    public function inputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'example' => ['type' => 'string', 'description' => 'O identificador (slug) ou o título do exemplo, como listado em get_digibee_flowspec_guide.'],
            ],
            'required' => ['example'],
        ];
    }

    public function handle(array $arguments, Actor $actor): ToolResult
    {
        $reference = (new Arguments($arguments))->required('example');
        $page = $this->context->example($reference);

        if ($page === null) {
            $known = $this->context->examples()->pluck('slug')->implode(', ');

            return ToolResult::failure("Exemplo \"{$reference}\" não encontrado. Disponíveis: " . ($known === '' ? 'nenhum.' : "{$known}."));
        }

        return ToolResult::document(['example' => $page->slug, 'title' => $page->title], (string) $page->documentation);
    }
}
