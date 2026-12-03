<?php

namespace App\Actions\Digibee;

use App\Models\DocumentationPage;
use App\Models\Notebook;
use App\Models\Solution;
use App\Services\DocumentationPageService;
use App\Support\Digibee\FlowspecContextNotebook;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Moves the Especialista em Integrações' guidelines and examples out of their
 * tables and into the context caderno (`FlowspecContextNotebook`), once, from
 * the migration that runs before those tables are dropped.
 *
 * It reads the tables with the query builder, never through models: the
 * models are deleted in the same change, and a migration must keep running on
 * a fresh database long after that. Nothing is lost on the way — an inactive
 * guideline or example goes to the "Inativos" section, which no tool serves,
 * rather than being dropped with its table. Pages are matched by title within
 * their section, so running it twice updates instead of duplicating.
 */
class MoveFlowspecContextToNotebook
{
    public function __construct(
        private readonly DocumentationPageService $pages,
        private readonly FlowspecContextNotebook $context,
    ) {}

    /** @return array{guidelines: int, examples: int, inactive: int} */
    public function handle(): array
    {
        $guidelines = Schema::hasTable('flowspec_guidelines')
            ? DB::table('flowspec_guidelines')->orderBy('title')->get()
            : collect();
        $examples = Schema::hasTable('flowspec_examples')
            ? DB::table('flowspec_examples')->orderBy('name')->get()
            : collect();

        $counts = ['guidelines' => 0, 'examples' => 0, 'inactive' => 0];

        if ($guidelines->isEmpty() && $examples->isEmpty()) {
            return $counts;
        }

        $notebook = $this->notebook();
        $sections = [];
        $section = fn (string $title) => $sections[$title] ??= $this->page($notebook, $title, null, null);

        foreach ($guidelines as $guideline) {
            $active = (bool) $guideline->is_active;
            $this->page(
                $notebook,
                $active ? $guideline->title : 'Diretiva — ' . $guideline->title,
                $section($active ? FlowspecContextNotebook::GUIDELINES : FlowspecContextNotebook::INACTIVE),
                (string) $guideline->content,
            );
            $active ? $counts['guidelines']++ : $counts['inactive']++;
        }

        foreach ($examples as $example) {
            $active = (bool) $example->is_active;
            $this->page(
                $notebook,
                $active ? $example->name : 'Exemplo — ' . $example->name,
                $section($active ? FlowspecContextNotebook::EXAMPLES : FlowspecContextNotebook::INACTIVE),
                $this->exampleMarkdown($example),
            );
            $active ? $counts['examples']++ : $counts['inactive']++;
        }

        return $counts;
    }

    /**
     * The page an example becomes: its description, its tags and connectors,
     * and the `{meta, flowSpec}` document itself in one `json` block — what
     * `get_digibee_flowspec_example` hands a model.
     */
    private function exampleMarkdown(object $example): string
    {
        $list = fn (?string $json) => collect(json_decode((string) $json, true) ?: [])
            ->map(fn (string $item) => "`{$item}`")
            ->implode(', ');

        $document = json_encode(
            json_decode((string) $example->flow_spec, true),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );

        return trim((string) $example->description) . "\n\n"
            . '- **Tags:** ' . ($list($example->tags) ?: '—') . "\n"
            . '- **Conectores:** ' . ($list($example->connectors) ?: '—') . "\n\n"
            . "```json\n{$document}\n```\n";
    }

    private function page(Notebook $notebook, string $title, ?DocumentationPage $parent, ?string $markdown): DocumentationPage
    {
        $page = $notebook->pages()
            ->where('parent_id', $parent?->id)
            ->where('title', $title)
            ->first()
            ?? $this->pages->create($notebook, $title, $parent);

        if ($markdown !== null) {
            $page->documentation = $markdown;
            $page->save();
        }

        return $page;
    }

    private function notebook(): Notebook
    {
        $name = $this->context->name();

        $notebook = Notebook::query()->where('name', $name)->first()
            ?? Notebook::create(['name' => $name, 'slug' => Notebook::uniqueSlug($name, 'digibee-flowspec')]);

        $solution = Solution::query()->whereFolded('name', 'digibee')->first();

        if ($solution !== null) {
            $notebook->solutions()->syncWithoutDetaching([$solution->id]);
        }

        return $notebook;
    }
}
