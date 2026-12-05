<?php

use App\Models\DocumentationPage;
use App\Models\Notebook;
use App\Services\DocumentationPageService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A data migration, run once on deploy, BEFORE the committee's tables are
 * dropped (the next migration): the Comitê de Arquitetura module was removed
 * on 2026-12-05, and what it held as context — the committee's guidelines and
 * its approved example submissions — becomes pages of the "CATI — Contexto"
 * caderno, beside the pages describing the process the module's code encoded.
 *
 * The logic lives here rather than in an Action because nothing else will
 * ever call it: the tables, the models and the module are all gone after this
 * deploy. It reads the tables with the query builder, so it keeps running on a
 * fresh database. Nothing is lost on the way — an inactive row goes to an
 * "Inativos" section rather than being dropped with its table — and pages are
 * matched by title within their section, so running it twice updates instead
 * of duplicating. A section page that already exists keeps its own text.
 *
 * Nothing to undo: the tables it read are gone after the next migration, and
 * the caderno is ordinary documentation from here on.
 */
return new class extends Migration
{
    private const NOTEBOOK_NAME = 'CATI — Contexto';

    private const NOTEBOOK_SLUG = 'cati-contexto';

    /** A submission's sections, in document order, with the labels the module printed. */
    private const SECTIONS = [
        'summary'         => 'Resumo da proposta',
        'current_state'   => 'Cenário atual',
        'objectives'      => 'Objetivos',
        'domains_data'    => 'Domínios e dados',
        'architecture'    => 'Arquitetura de solução',
        'operating_model' => 'Modelo de operação',
        'benefits_risks'  => 'Benefícios e riscos',
        'legacy_impact'   => 'Impactos em integrações e legados',
        'standards'       => 'Padrões adotados',
        'plan_costs'      => 'Plano de implementação e custos',
        'alternatives'    => 'Alternativas avaliadas',
    ];

    public function up(): void
    {
        $guidelines = Schema::hasTable('cati_guidelines')
            ? DB::table('cati_guidelines')->orderBy('title')->get()
            : collect();
        $examples = Schema::hasTable('cati_examples')
            ? DB::table('cati_examples')->orderBy('name')->get()
            : collect();

        if ($guidelines->isEmpty() && $examples->isEmpty()) {
            return;
        }

        $pages = app(DocumentationPageService::class);
        $notebook = Notebook::query()->where('slug', self::NOTEBOOK_SLUG)->first()
            ?? Notebook::create(['name' => self::NOTEBOOK_NAME, 'slug' => Notebook::uniqueSlug(self::NOTEBOOK_NAME, self::NOTEBOOK_SLUG)]);

        $sections = [];
        $section = fn (string $title) => $sections[$title] ??= $this->page($pages, $notebook, $title, null, null);

        foreach ($guidelines as $guideline) {
            $active = (bool) $guideline->is_active;
            $this->page(
                $pages,
                $notebook,
                $active ? $guideline->title : 'Diretiva — ' . $guideline->title,
                $section($active ? 'Diretivas' : 'Inativos'),
                $this->withSource((string) $guideline->content, $guideline->source),
            );
        }

        foreach ($examples as $example) {
            $active = (bool) $example->is_active;
            $this->page(
                $pages,
                $notebook,
                $active ? $example->name : 'Exemplo — ' . $example->name,
                $section($active ? 'Exemplos' : 'Inativos'),
                $this->withSource($this->exampleMarkdown($example), $example->source),
            );
        }
    }

    public function down(): void {}

    /**
     * An approved submission as a page: its summary, its tags (what the
     * interview matched a new submission against — category, cloud, hosting)
     * and each section under its own heading, in document order. A key the
     * module no longer named still comes across, under the key itself.
     */
    private function exampleMarkdown(object $example): string
    {
        $tags = collect(json_decode((string) $example->tags, true) ?: [])
            ->map(fn ($tag) => "`{$tag}`")
            ->implode(', ');

        $texts = json_decode((string) $example->sections, true) ?: [];
        $blocks = [trim((string) $example->summary), '- **Tags:** ' . ($tags ?: '—')];

        // The known sections first, in document order; any other key after them.
        foreach (self::SECTIONS + array_combine(array_keys($texts), array_keys($texts)) as $key => $label) {
            $text = is_string($texts[$key] ?? null) ? trim($texts[$key]) : '';

            if ($text !== '') {
                $blocks[] = "## {$label}\n\n{$text}";
            }
        }

        return implode("\n\n", array_filter($blocks, fn (string $block) => $block !== '')) . "\n";
    }

    private function withSource(string $markdown, ?string $source): string
    {
        return filled($source) ? rtrim($markdown) . "\n\n_Fonte: {$source}_\n" : $markdown;
    }

    private function page(DocumentationPageService $pages, Notebook $notebook, string $title, ?DocumentationPage $parent, ?string $markdown): DocumentationPage
    {
        $page = $notebook->pages()
            ->where('parent_id', $parent?->id)
            ->where('title', $title)
            ->first()
            ?? $pages->create($notebook, $title, $parent);

        if ($markdown !== null) {
            $page->documentation = $markdown;
            $page->save();
        }

        return $page;
    }
};
