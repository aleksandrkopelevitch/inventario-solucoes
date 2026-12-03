<?php

namespace App\Http\Controllers;

use App\Actions\Documentation\RevealPageSecret;
use App\Contracts\Documentable;
use App\Http\Requests\RevealPageSecretRequest;
use App\Http\Requests\SearchDocumentationRequest;
use App\Models\DocumentationPage;
use App\Models\Notebook;
use App\Services\Documentation\DocumentationReader;
use App\Services\DocumentationPageService;
use App\Services\DocumentationSearchService;
use App\Support\Documentation\DocumentationMediaResponse;
use App\Support\Documentation\ReaderUrls;
use App\View\Components\Documentation\SearchResults;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The internal knowledge base (`/docs`) — the cadernos an admin has published,
 * readable by anybody signed in with a Leo account.
 *
 * SEMI-public, and the word is doing real work. The magic link beside it
 * (`PublicDocumentationController`) carries no identity at all: whoever holds
 * the URL reads the caderno, which is what makes it the right tool for a vendor
 * and the wrong one for "everybody here". This surface is the other half — an
 * account is required, Entra SSO is how most of them arrive
 * (`Auth\EntraController`), and only what an admin published is shown.
 *
 * **The screen is `DocumentationReader`**, shared byte for byte with the magic
 * link. What this controller adds is the audience and one extra affordance: a
 * caderno SWITCHER in the top bar, which the magic link cannot have because a
 * token grants exactly one caderno. Here the reader has an account, so "what
 * else is published" is a question that can honestly be answered.
 *
 * **Every endpoint re-asks whether the caderno is published**, including the
 * two that are reached by id rather than by browsing (`file`, `search`). That is the whole authorization of this surface
 * and it is deliberately NOT a policy: `NotebookPolicy` answers about the
 * caderno as an object of editing, and it says `true` for every `Viewer` —
 * including for the two hundred cadernos nobody published.
 *
 * An unpublished caderno 404s for an ADMIN too, which is a deliberate choice
 * rather than an oversight. `/docs` exists so that "what has been published"
 * can be answered by looking at it; a surface that shows more to the person who
 * decides what is on it cannot answer that question. An admin previewing before
 * they publish reads the same text at `notebooks/{notebook}/{page}`.
 */
class KnowledgeBaseController extends Controller
{
    public function __construct(
        private readonly DocumentationReader $reader,
        private readonly DocumentationPageService $pages,
    ) {}

    /**
     * The landing: the home caderno's first page, beside a rail listing every
     * published caderno.
     *
     * The text is a caderno's page (`Notebook::scopeHome()`) rather than a
     * view, so whoever maintains the knowledge base edits its front door in the
     * same editor as everything behind it — images, hints, cards and all — and
     * it is rendered by the same `DocumentationReader` as every other page,
     * links and media scoped to the home caderno like anywhere else.
     *
     * Without a published home it falls back to the plain list of cadernos as
     * cards: there is still a real question to answer ("o que tem aqui") and a
     * state a redirect could not express, which is that nothing is published.
     */
    public function index(): View
    {
        $home = Notebook::query()->home()->first();
        $page = $home ? $this->pages->firstPage($home) : null;

        return view('docs.index', [
            'notebooks' => $this->published(),
            'home'      => $page
                ? $this->reader->payload($home, $page, ReaderUrls::knowledgeBase($home))
                : null,
            'editUrl' => $home ? $this->editUrl($home, $page) : null,
        ]);
    }

    /**
     * First page of the caderno's tree (or none, if it has no page yet).
     *
     * The home caderno is sent to `/docs`, which is where its first page is
     * read: answering here too would be the same text under a second address,
     * with the page tree in the rail instead of the cadernos.
     */
    public function notebook(Notebook $notebook): View|RedirectResponse
    {
        $this->guard($notebook);

        if ($notebook->is_home) {
            return redirect()->route('docs.index');
        }

        return $this->render($notebook, $this->pages->firstPage($notebook));
    }

    /**
     * One page.
     *
     * `{page}` IS model-bound here, unlike on the magic link — the route is
     * `scopeBindings()`ed, so it resolves through `Notebook::pages()` and a
     * slug belonging to another caderno 404s instead of being found globally
     * (a page slug is unique per caderno, never across them).
     */
    public function page(Notebook $notebook, DocumentationPage $page): View
    {
        $this->guard($notebook);

        return $this->render($notebook, $page);
    }

    /**
     * The command palette, over every published caderno or over one of them.
     *
     * One endpoint for both, chosen by `notebook`: the palette's caderno
     * selector (and its chips) only change that one parameter. With a slug it
     * is the caderno's own search, exactly what the magic link answers; without
     * one it is `DocumentationSearchService::searchAll()` over the same list the
     * rail shows — the home caderno left out, since its text is the landing
     * itself rather than documentation.
     *
     * A slug that names no published caderno 404s, like every `/docs` endpoint
     * reached by something other than browsing (see `guard()`).
     */
    public function search(SearchDocumentationRequest $request, DocumentationSearchService $search): JsonResponse
    {
        $query = (string) ($request->validated('q') ?? '');
        $filters = (array) ($request->validated('filter') ?? []);
        $notebooks = self::searchableNotebooks();
        $slug = $request->validated('notebook');

        if (filled($slug)) {
            $notebook = $notebooks->firstWhere('slug', $slug) ?? abort(404);

            $payload = $this->reader->resolveSearchUrls(
                $search->search($notebook, $query, $filters),
                ReaderUrls::knowledgeBase($notebook),
            );
        } else {
            $payload = $this->reader->resolveSearchUrlsAcross(
                $search->searchAll($notebooks, $query, $filters),
                $notebooks,
            );
        }

        return response()->json([
            'total'          => $payload['total'],
            'updatableSlots' => [SearchResults::slot($payload)],
        ]);
    }

    /**
     * What the palette can search: the rail's cadernos, without the eager-loaded
     * solutions the rail needs and the search does not.
     *
     * @return Collection<int, Notebook>
     */
    public static function searchableNotebooks(): Collection
    {
        return Notebook::query()
            ->published()
            ->where('is_home', false)
            ->orderBy('name')
            ->get();
    }

    /**
     * Reveals ONE protected value of a page in a published caderno.
     *
     * Identical rules to every other surface (`RevealPageSecret`): an admin
     * reads it outright, everybody else types the caderno's secret code, and
     * five attempts per reader per twelve hours. Counted by USER id here rather
     * than by IP — there is an identity on this surface, and counting by IP
     * would have a whole office share one allowance.
     */
    public function revealSecret(
        RevealPageSecretRequest $request,
        Notebook $notebook,
        DocumentationPage $page,
        string $secret,
        RevealPageSecret $reveal,
    ): JsonResponse {
        $this->guard($notebook);

        return response()->json([
            'value' => $reveal->handle(
                $notebook,
                $page,
                $secret,
                $request->validated()['code'] ?? null,
                $request->user(),
                RevealPageSecret::readerScope($request->user()),
            ),
        ]);
    }

    /**
     * Media embedded in a page of this caderno.
     *
     * A route of its own rather than `files.show`, and the reason is specific
     * to this surface: `MediaController::show()` authorizes by COLLECTION NAME
     * alone, so it would serve any documentation media in the app, including
     * pages of cadernos nobody published. `/docs` shows what was published and
     * nothing else, for every request it answers.
     */
    public function file(Request $request, Notebook $notebook, Media $media): BinaryFileResponse
    {
        $this->guard($notebook);

        $owner = $media->model;

        $allowed = $media->collection_name === Documentable::DOCS_COLLECTION
            && $owner instanceof DocumentationPage
            && (int) $owner->notebook_id === $notebook->id;

        abort_unless($allowed, 404);

        return DocumentationMediaResponse::for($media, $request);
    }

    /**
     * The cadernos `/docs` lists, ordered by name — the landing's rail and the
     * switcher.
     *
     * Without the home caderno: it is the landing itself, reached through the
     * brand and "Ver todos os cadernos", and listing it among the others would
     * offer "the page you came from" as one more caderno to read.
     *
     * @return Collection<int, Notebook>
     */
    public static function publishedNotebooks(): Collection
    {
        return Notebook::query()
            ->published()
            ->where('is_home', false)
            ->with('solutions:id,name')
            ->orderBy('name')
            ->get();
    }

    /** @return Collection<int, Notebook> */
    private function published(): Collection
    {
        return self::publishedNotebooks();
    }

    /**
     * 404 for a caderno this surface does not carry.
     *
     * A 404 and not a 403: `/docs/{slug}` is addressable by guessing, and
     * telling somebody "that caderno exists, you just may not read it" is a
     * disclosure the screen has no reason to make.
     */
    private function guard(Notebook $notebook): void
    {
        abort_unless($notebook->isPublished(), 404);
    }

    private function render(Notebook $notebook, ?DocumentationPage $current): View
    {
        return view('docs.reader', [
            ...$this->reader->payload($notebook, $current, ReaderUrls::knowledgeBase($notebook)),
            // The switcher. Only this surface has one: a magic-link token
            // grants exactly one caderno, so there is nothing to switch to.
            'published' => $this->published(),
            'editUrl'   => $this->editUrl($notebook, $current),
        ]);
    }

    /**
     * Where the page being read is edited — for a reader who may edit it, and
     * null for everybody else, so the top bar shows the "Editar" link only to
     * a Documentation Editor (or an admin).
     *
     * Asked of the CADERNO's policy, not the page's: `DocumentationPagePolicy::
     * update` only delegates to it, and asking the caderno directly saves the
     * `$page->notebook` lookup. A caderno with no page yet is edited from its
     * own screen, which is where its first page is created.
     */
    private function editUrl(Notebook $notebook, ?DocumentationPage $page): ?string
    {
        if (! request()->user()?->can('update', $notebook)) {
            return null;
        }

        return $page
            ? route('notebooks.pages.edit', [$notebook, $page])
            : route('notebooks.show', $notebook);
    }
}
