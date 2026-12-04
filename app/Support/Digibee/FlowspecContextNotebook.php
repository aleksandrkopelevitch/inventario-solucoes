<?php

namespace App\Support\Digibee;

use App\Models\DocumentationPage;
use App\Models\Notebook;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Where the house context for writing a flowSpec lives: the guidelines
 * ("Diretivas") and the example pipelines ("Exemplos"), one page each, under
 * two section pages found by TITLE beneath a ROOT page found by slug.
 *
 * It replaced the Especialista em Integrações' two tables on 2026-12-03, when
 * flowSpecs stopped being generated inside iSol and started being written by
 * the person's own agent through the MCP. A caderno, not a table, because the
 * content is prose a person edits (and an Editor's agent can edit through
 * `update_page`), and the documentation module already gives it an editor,
 * history and search. The `get_digibee_flowspec_*` tools read it directly
 * rather than through `ReadableNotebooks`, so it serves without being
 * published.
 *
 * Location: the caderno by its SLUG and, inside it, the page by its slug
 * (`services.digibee.flowspec_context.*`). The same day it was created as a
 * caderno of its own, the user moved it under the "flow-spec" page of the
 * Digibee platform docs caderno — a rename had already hidden it from a
 * name-based lookup, so both halves are slugs, which renames and moves within
 * the caderno keep. An empty page slug means the sections are root pages of
 * the caderno. The sections themselves are still found by TITLE: renaming
 * "Diretivas" or "Exemplos" hides their pages.
 *
 * Sharing the docs caderno is safe: `ImportDigibeeDocsNotebook` matches its
 * pages by title within parent and never deletes the ones it did not make.
 *
 * The tools that read it belong to the Documentation module, so every account
 * that reads the documentation gets them (the user's call, 2026-12-03) —
 * without the Integrations module, which would also open the production log
 * tools.
 */
class FlowspecContextNotebook
{
    public const GUIDELINES = 'Diretivas';

    public const EXAMPLES = 'Exemplos';

    /**
     * Reference material read on demand (component templates, architecture
     * patterns, BigQuery, known errors): what the `digibee-flowspec` skill
     * kept in its `references/` folder, moved here on 2026-12-04. Too long
     * to inline in every guide answer, so the guide lists the titles and
     * `get_digibee_flowspec_reference` serves one.
     */
    public const REFERENCES = 'Referências';

    /** Inactive guidelines and examples the move kept, which no tool serves. */
    public const INACTIVE = 'Inativos';

    /** The title the root page is CREATED with; it is found by slug afterwards. */
    public const ROOT_TITLE = 'Flow Spec';

    public function slug(): string
    {
        return (string) config('services.digibee.flowspec_context.notebook');
    }

    public function pageSlug(): string
    {
        return (string) config('services.digibee.flowspec_context.page');
    }

    /** Where to look, as a person would type it: `caderno/pagina`. */
    public function location(): string
    {
        return trim($this->slug() . '/' . $this->pageSlug(), '/');
    }

    public function notebook(): ?Notebook
    {
        return Notebook::query()->where('slug', $this->slug())->first();
    }

    /** The page the sections hang from; null when they are root pages, or when it is missing. */
    public function root(?Notebook $notebook = null): ?DocumentationPage
    {
        $notebook ??= $this->notebook();

        if ($notebook === null || $this->pageSlug() === '') {
            return null;
        }

        return $notebook->pages()->where('slug', $this->pageSlug())->first();
    }

    /** @return Collection<int, DocumentationPage> */
    public function guidelines(): Collection
    {
        return $this->section(self::GUIDELINES);
    }

    /** @return Collection<int, DocumentationPage> */
    public function examples(): Collection
    {
        return $this->section(self::EXAMPLES);
    }

    /** @return Collection<int, DocumentationPage> */
    public function references(): Collection
    {
        return $this->section(self::REFERENCES);
    }

    /** One example by its page slug or its title, case and accents folded. */
    public function example(string $reference): ?DocumentationPage
    {
        return $this->find($this->examples(), $reference);
    }

    /** One reference page by its slug or its title, case and accents folded. */
    public function reference(string $reference): ?DocumentationPage
    {
        return $this->find($this->references(), $reference);
    }

    /** @param Collection<int, DocumentationPage> $pages */
    private function find(Collection $pages, string $reference): ?DocumentationPage
    {
        $wanted = Str::lower(Str::ascii(trim($reference)));

        return $pages->first(fn (DocumentationPage $page) => $page->slug === trim($reference)
            || Str::lower(Str::ascii($page->title)) === $wanted);
    }

    /** @return Collection<int, DocumentationPage> */
    private function section(string $title): Collection
    {
        $notebook = $this->notebook();

        if ($notebook === null) {
            return collect();
        }

        $root = $this->root($notebook);

        if ($root === null && $this->pageSlug() !== '') {
            return collect();
        }

        $section = $notebook->pages()->where('parent_id', $root?->id)->where('title', $title)->first();

        if ($section === null) {
            return collect();
        }

        return $section->children()
            ->get(['id', 'notebook_id', 'parent_id', 'title', 'slug', 'documentation', 'position']);
    }
}
