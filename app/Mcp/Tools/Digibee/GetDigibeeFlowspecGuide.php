<?php

namespace App\Mcp\Tools\Digibee;

use App\Actions\Digibee\ImportDigibeeDocsNotebook;
use App\Enums\AccessModule;
use App\Mcp\Actor;
use App\Mcp\Tool;
use App\Mcp\ToolResult;
use App\Models\DocumentationPage;
use App\Support\Digibee\ConnectorReference;
use App\Support\Digibee\FlowspecContextNotebook;
use Illuminate\Support\Str;

/**
 * The entry point for an agent writing a Digibee flowSpec: the platform rules
 * the validator enforces, the house guidelines, the component catalog, and an
 * index of what the other four `*_digibee_*` context tools can fetch.
 *
 * It is what the Especialista em Integrações' system prompt used to be, now
 * that the agent writing the flowSpec is the person's own (removed
 * 2026-12-03). The rules are versioned with the validator
 * (`resources/data/mcp/digibee-flowspec-guide.md`), because they describe
 * what the code checks; the guidelines and examples are a caderno people edit
 * (`FlowspecContextNotebook`), read live on every call.
 */
class GetDigibeeFlowspecGuide implements Tool
{
    public const GUIDE = 'data/mcp/digibee-flowspec-guide.md';

    public function __construct(
        private readonly FlowspecContextNotebook $context,
        private readonly ConnectorReference $reference,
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
        return 'get_digibee_flowspec_guide';
    }

    public function title(): string
    {
        return 'Roteiro para escrever um flowSpec Digibee';
    }

    public function description(): string
    {
        return <<<'TXT'
        Chame ANTES de escrever, alterar ou revisar um pipeline Digibee (um flowSpec,
        {"meta", "flowSpec"}) para a Leo Madeiras. Devolve as regras de plataforma que o
        validador checa, as diretivas da casa, o catálogo de componentes permitidos, a lista
        dos exemplos reais disponíveis e o nome dos conectores com referência.

        Depois use get_digibee_connector_reference (parâmetros de cada conector),
        get_digibee_flowspec_example (um pipeline real como modelo),
        get_digibee_flowspec_reference (modelos de componentes, padrões, BigQuery, erros
        conhecidos) e validate_digibee_flowspec (antes de entregar). Não lê execuções nem logs: para isso
        são as ferramentas *_digibee_logs / *_digibee_execution*.
        TXT;
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass, 'required' => []];
    }

    public function handle(array $arguments, Actor $actor): ToolResult
    {
        $sections = [(string) file_get_contents(resource_path(self::GUIDE))];

        $guidelines = $this->context->guidelines();
        $sections[] = "## 3. Diretivas da casa\n\n" . ($guidelines->isEmpty()
            ? "Nenhuma diretiva cadastrada (em `{$this->context->location()}`, seção \"" . FlowspecContextNotebook::GUIDELINES . '").'
            : $guidelines->map(fn (DocumentationPage $page) => "### {$page->title}\n\n" . trim((string) $page->documentation))->implode("\n\n"));

        $sections[] = "## 4. Catálogo de componentes permitidos\n\n```json\n"
            . trim((string) file_get_contents(database_path('data/digibee_component_catalog.json'))) . "\n```";

        $examples = $this->context->examples();
        $sections[] = "## 5. Exemplos (get_digibee_flowspec_example)\n\n" . ($examples->isEmpty()
            ? 'Nenhum exemplo cadastrado.'
            : $examples->map(fn (DocumentationPage $page) => "- `{$page->slug}` — {$page->title}: " . $this->summary($page))->implode("\n"));

        $references = $this->context->references();
        $sections[] = "## 6. Referências (get_digibee_flowspec_reference)\n\n" . ($references->isEmpty()
            ? 'Nenhuma referência cadastrada.'
            : $references->map(fn (DocumentationPage $page) => "- `{$page->slug}` — {$page->title}: " . $this->summary($page))->implode("\n"));

        $connectors = $this->reference->connectors();
        $sections[] = "## 7. Conectores com referência (get_digibee_connector_reference)\n\n"
            . ($connectors === [] ? 'Nenhuma referência gerada ainda.' : implode(', ', array_map(fn (string $c) => "`{$c}`", $connectors)) . '.');

        $docs = ImportDigibeeDocsNotebook::find()?->slug;

        if ($docs !== null) {
            $sections[] = "## 8. Documentação da plataforma\n\nCaderno `{$docs}` — use search_documentation / get_documentation_page.";
        }

        return ToolResult::text(implode("\n\n", $sections));
    }

    /** The first line of an example's page: its description. */
    private function summary(DocumentationPage $page): string
    {
        $first = Str::of((string) $page->documentation)->trim()->explode("\n")->first();

        return Str::limit(trim((string) $first), 160);
    }
}
