<?php

namespace App\Support\Digibee;

use App\Models\DocumentationPage;
use App\Models\Notebook;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The caderno that holds the house context for writing a flowSpec: the
 * guidelines ("Diretivas") and the example pipelines ("Exemplos"), one page
 * each, under two root sections found by TITLE.
 *
 * It replaced the Especialista em Integrações' two tables on 2026-12-03, when
 * flowSpecs stopped being generated inside iSol and started being written by
 * the person's own agent through the MCP. A caderno, not a table, because the
 * content is prose a person edits (and an Editor's agent can edit through
 * `update_page`), and the documentation module already gives it an editor,
 * history and search. The `get_digibee_flowspec_*` tools read it directly
 * rather than through `ReadableNotebooks`: it is house context for writing
 * a pipeline, not the published knowledge base, so it does not have to be
 * published to be served.
 *
 * The caderno is found by its SLUG (`config('services.digibee.flowspec_context_notebook')`),
 * which a rename keeps — it was renamed the day it was created, and finding it
 * by name hid it from every tool. The two sections are still found by TITLE:
 * renaming "Diretivas" or "Exemplos" hides their pages.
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

    /** Inactive guidelines and examples the move kept, which no tool serves. */
    public const INACTIVE = 'Inativos';

    /** The name the caderno is CREATED with; it is found by slug afterwards. */
    public const DEFAULT_NAME = 'Digibee — Contexto para flowSpec';

    public function slug(): string
    {
        return (string) config('services.digibee.flowspec_context_notebook');
    }

    public function notebook(): ?Notebook
    {
        return Notebook::query()->where('slug', $this->slug())->first();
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

    /** One example by its page slug or its title, case and accents folded. */
    public function example(string $reference): ?DocumentationPage
    {
        $wanted = Str::lower(Str::ascii(trim($reference)));

        return $this->examples()->first(fn (DocumentationPage $page) => $page->slug === trim($reference)
            || Str::lower(Str::ascii($page->title)) === $wanted);
    }

    /** @return Collection<int, DocumentationPage> */
    private function section(string $title): Collection
    {
        $notebook = $this->notebook();
        $section = $notebook?->pages()->whereNull('parent_id')->where('title', $title)->first();

        if ($section === null) {
            return collect();
        }

        return $section->children()
            ->get(['id', 'notebook_id', 'parent_id', 'title', 'slug', 'documentation', 'position']);
    }
}
