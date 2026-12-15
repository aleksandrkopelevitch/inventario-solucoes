<?php

use App\Enums\UserRole;
use App\Models\DocumentationPage;
use App\Models\Notebook;
use App\Models\Solution;
use App\Models\User;
use App\Support\GitbookRenderer;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

function docsAdmin(): User
{
    return User::factory()->create(['role' => UserRole::Admin->value]);
}

/** Creates a documentation page already hanging off a caderno. */
function notebookPage(Notebook $notebook, ?string $documentation = null): DocumentationPage
{
    return DocumentationPage::factory()->for($notebook)->create(['documentation' => $documentation]);
}

/*
|--------------------------------------------------------------------------
| Caderno — page tree: create / rename / move / delete
|--------------------------------------------------------------------------
*/

it('opens the first page automatically from the caderno, creating one if none exists', function () {
    $notebook = Notebook::factory()->create();

    $response = $this->actingAs(docsAdmin())
        ->get(route('notebooks.show', $notebook))
        ->assertRedirect();

    $page = $notebook->pages()->sole();
    expect($page->title)->toBe('Página inicial')
        ->and($response->headers->get('Location'))->toBe(route('notebooks.pages.edit', [$notebook, $page]));
});

it('never creates a page for a viewer browsing an empty caderno, sending them back to the catalog', function () {
    // A GET must not write. The catalog links here for empty cadernos too, so a
    // viewer following that link used to silently trigger the placeholder-page
    // creation.
    $notebook = Notebook::factory()->create();

    $this->actingAs(User::factory()->create()) // viewer
        ->get(route('notebooks.show', $notebook))
        ->assertRedirect(route('notebooks.index'));

    expect($notebook->pages()->count())->toBe(0);
});

it('reuses the existing first page instead of creating another one', function () {
    $notebook = Notebook::factory()->create();
    $page = notebookPage($notebook, '# Oi');

    $this->actingAs(docsAdmin())->get(route('notebooks.show', $notebook));

    expect($notebook->pages()->count())->toBe(1)
        ->and($notebook->pages()->first()->is($page))->toBeTrue();
});

it('lets an admin create a second page in a caderno', function () {
    $notebook = Notebook::factory()->create();
    notebookPage($notebook);

    $response = $this->actingAs(docsAdmin())
        ->postJson(route('notebooks.pages.store', $notebook), ['title' => 'Guia de troubleshooting'])
        ->assertOk()
        ->assertJson(['type' => 'success']);

    expect($notebook->pages()->count())->toBe(2);
    $newPage = $notebook->pages()->where('title', 'Guia de troubleshooting')->sole();
    expect($response->json('redirect'))->toBe(route('notebooks.pages.edit', [$notebook, $newPage]));
});

it('forbids a viewer from creating a page', function () {
    $notebook = Notebook::factory()->create();

    $this->actingAs(User::factory()->create())
        ->postJson(route('notebooks.pages.store', $notebook), ['title' => 'X'])
        ->assertForbidden();

    expect($notebook->pages()->count())->toBe(0);
});

it('renames a page without changing its slug', function () {
    $notebook = Notebook::factory()->create();
    $page = notebookPage($notebook);
    $originalSlug = $page->slug;

    $this->actingAs(docsAdmin())
        ->patchJson(route('notebooks.pages.rename', [$notebook, $page]), ['title' => 'Novo título'])
        ->assertOk()
        ->assertJson(['type' => 'success']);

    expect($page->fresh())
        ->title->toBe('Novo título')
        ->slug->toBe($originalSlug);
});

it('moves a page up and down among its siblings', function () {
    $notebook = Notebook::factory()->create();
    $first = notebookPage($notebook);
    $second = notebookPage($notebook);
    $first->update(['position' => 0]);
    $second->update(['position' => 1]);

    $this->actingAs(docsAdmin())
        ->patchJson(route('notebooks.pages.move', [$notebook, $second]), ['direction' => 'up'])
        ->assertOk();

    expect($second->fresh()->position)->toBe(0)
        ->and($first->fresh()->position)->toBe(1);
});

it('deletes a page and redirects to the next remaining one', function () {
    $notebook = Notebook::factory()->create();
    $first = notebookPage($notebook);
    $second = notebookPage($notebook);
    $first->update(['position' => 0]);
    $second->update(['position' => 1]);

    $response = $this->actingAs(docsAdmin())
        ->deleteJson(route('notebooks.pages.destroy', [$notebook, $first]))
        ->assertOk();

    $this->assertModelMissing($first);
    expect($response->json('redirect'))->toBe(route('notebooks.pages.edit', [$notebook, $second]));
});

it('deletes the last page and redirects back to the caderno', function () {
    $notebook = Notebook::factory()->create();
    $page = notebookPage($notebook);

    $response = $this->actingAs(docsAdmin())
        ->deleteJson(route('notebooks.pages.destroy', [$notebook, $page]))
        ->assertOk();

    expect($response->json('redirect'))->toBe(route('notebooks.show', $notebook));
});

/*
|--------------------------------------------------------------------------
| Solution — save content / authorization / screen
|--------------------------------------------------------------------------
*/

it('lets an admin save a page documentation', function () {
    $notebook = Notebook::factory()->create();
    $page = notebookPage($notebook);

    $this->actingAs(docsAdmin())
        ->patchJson(route('notebooks.pages.update', [$notebook, $page]), ['documentation' => "# Título\n\nCorpo.", 'base_version' => $page->fresh()->version()])
        ->assertOk()
        ->assertJson(['type' => 'success']);

    expect($page->fresh()->documentation)->toBe("# Título\n\nCorpo.");
});

it('answers a save with the page authorship alone, not cards that live on other screens', function () {
    // The solution's cadernos card exists only on the solution's page, never on
    // the editor a save comes from; rendering one per linked solution on every
    // autosave was work the browser threw away.
    $notebook = Notebook::factory()->create();
    $page = notebookPage($notebook);
    $notebook->solutions()->attach(Solution::factory()->count(2)->create());

    $response = $this->actingAs(docsAdmin())
        ->patchJson(route('notebooks.pages.update', [$notebook, $page]), ['documentation' => 'Oi', 'base_version' => $page->fresh()->version()])
        ->assertOk();

    expect(collect($response->json('updatableSlots'))->pluck('id')->all())->toBe(['page-authorship-slot']);
});

it('forbids a viewer from saving page documentation', function () {
    $notebook = Notebook::factory()->create();
    $page = notebookPage($notebook);

    $this->actingAs(User::factory()->create()) // viewer
        ->patchJson(route('notebooks.pages.update', [$notebook, $page]), ['documentation' => 'x', 'base_version' => $page->fresh()->version()])
        ->assertForbidden();

    expect($page->fresh()->documentation)->toBeNull();
});

it('shows the block editor to an admin on the page docs screen', function () {
    $notebook = Notebook::factory()->create();
    $page = notebookPage($notebook, '# Oi');

    $this->actingAs(docsAdmin())
        ->get(route('notebooks.pages.edit', [$notebook, $page]))
        ->assertOk()
        ->assertSee('data-ak-docs-editor', false);
});

it('shows read-only rendered html to a viewer on the page docs screen', function () {
    $notebook = Notebook::factory()->create();
    $page = notebookPage($notebook, '# Olá mundo');

    $response = $this->actingAs(User::factory()->create())
        ->get(route('notebooks.pages.edit', [$notebook, $page]))
        ->assertOk();

    expect($response->getContent())
        ->toContain('html-content')
        ->toContain('<h1>Olá mundo')
        ->toContain('heading-permalink')
        ->not->toContain('data-ak-docs-editor');
});

it('404s a page that does not belong to the caderno in the url', function () {
    $notebook = Notebook::factory()->create();
    $other = Notebook::factory()->create();
    $page = notebookPage($other, '# Doc');

    $this->actingAs(docsAdmin())
        ->get(route('notebooks.pages.edit', [$notebook, $page]))
        ->assertNotFound();
});

/*
|--------------------------------------------------------------------------
| The page and its caderno
|--------------------------------------------------------------------------
*/

it('links a page back to its caderno and lists it in the pages rail', function () {
    $notebook = Notebook::factory()->create(['name' => 'AllStrategy']);
    $page = notebookPage($notebook, '# Doc');
    $page->update(['title' => 'Visão geral']);

    $response = $this->actingAs(docsAdmin())
        ->get(route('notebooks.pages.edit', [$notebook, $page]))
        ->assertOk();

    expect($response->getContent())
        // The ↗ beside the caderno's name (rail title + collapsed crumb) is
        // what replaced the old back arrow.
        ->toContain('href="' . route('notebooks.show', $notebook) . '"')
        // The current page is listed (and linked) in the collapsible pages rail.
        ->toMatch('/>\s*Visão geral\s*<\/a>/')
        // Collapsible pages rail (mirrors flowSpec): the aside + its toggle.
        ->toContain('id="docs-sidebar"')
        ->toContain('data-ak-toggle="docs-sidebar"')
        // One button, both mechanics: `md:` collapses the in-flow rail by
        // width, `max-md:` slides the off-canvas overlay in. Each set is inert
        // on the other's side of the breakpoint, so toggling them together can
        // never leave the two states disagreeing.
        ->toContain('data-ak-toggle-classes="md:!w-0 md:!border-r-0 max-md:!translate-x-0"');
});

it('titles the pages rail with the caderno, not the generic word "Páginas"', function () {
    $notebook = Notebook::factory()->create(['name' => 'Active Directory / Entra ID']);
    $page = notebookPage($notebook, '# Doc');
    $page->update(['title' => 'Visão geral']);

    $content = $this->actingAs(docsAdmin())
        ->get(route('notebooks.pages.edit', [$notebook, $page]))
        ->assertOk()
        ->getContent();

    expect($content)
        ->toContain('Active Directory / Entra ID')
        ->not->toContain('>Páginas<')
        // Collapsed-rail crumb: same name again in the top bar, hidden until
        // toggle.js flips it in (`docs-sidebar-closed-state`).
        ->toContain('id="docs-sidebar-closed-state"')
        // …and the back arrow it replaced is gone.
        ->not->toContain('aria-label="Voltar"');
});

it('gives the pages rail a working mobile affordance instead of hiding it outright', function () {
    // Regression test: the rail used to be `max-md:hidden` (display:none),
    // so on a phone the toggle button was visible and clickable but could
    // never reveal anything — leaving no way to switch pages from inside
    // the editor. It's now an off-canvas overlay, which needs BOTH a
    // trigger and its own dismiss (the overlay covers the top bar).
    $notebook = Notebook::factory()->create();
    $page = notebookPage($notebook, '# Doc');

    $content = $this->actingAs(docsAdmin())
        ->get(route('notebooks.pages.edit', [$notebook, $page]))
        ->assertOk()
        ->getContent();

    // Scoped to the rail's own opening tag: `max-md:hidden` is legitimately
    // used elsewhere on this page (e.g. the desktop-only crumb).
    preg_match('/<aside id="docs-sidebar"[^>]*>/', $content, $aside);

    expect($aside[0] ?? '')
        ->not->toContain('max-md:hidden') // the rail itself is no longer display:none'd
        ->toContain('max-md:-translate-x-full')
        // Exactly two controls drive the overlay: the top-bar trigger and
        // the dismiss inside it. Both carry the SAME full class list, so the
        // desktop and mobile collapse states can't drift apart.
        ->and(substr_count($content, 'data-ak-toggle-classes="md:!w-0 md:!border-r-0 max-md:!translate-x-0"'))->toBe(2);
});

it('shows relationships on the solution page', function () {
    $solution = Solution::factory()->create();

    $response = $this->actingAs(docsAdmin())
        ->get(route('solutions.show', $solution))
        ->assertOk();

    expect($response->getContent())->toContain('Relacionamentos');
});

/*
|--------------------------------------------------------------------------
| Media — upload + serving (per page, now)
|--------------------------------------------------------------------------
*/

it('uploads documentation media and serves it via /files/{id}', function () {
    Storage::fake('public');
    $notebook = Notebook::factory()->create();
    $page = notebookPage($notebook);

    $response = $this->actingAs(docsAdmin())
        ->post(route('notebooks.pages.media', [$notebook, $page]), [
            'file' => UploadedFile::fake()->image('diagrama.png', 200, 120),
        ])
        ->assertOk()
        ->assertJson(['success' => 1]);

    $mediaId = $response->json('file.mediaId');
    expect($mediaId)->toBeInt()
        ->and($response->json('file.url'))->toContain('/files/' . $mediaId);

    expect($page->fresh()->getMedia('docs'))->toHaveCount(1);

    // The authenticated route serves the file.
    $this->actingAs(docsAdmin())
        ->get(route('files.show', $mediaId))
        ->assertOk()
        ->assertHeader('content-type', 'image/png');
});

it('forbids a viewer from uploading documentation media', function () {
    Storage::fake('public');
    $notebook = Notebook::factory()->create();
    $page = notebookPage($notebook);

    $this->actingAs(User::factory()->create())
        ->post(route('notebooks.pages.media', [$notebook, $page]), [
            'file' => UploadedFile::fake()->image('x.png'),
        ])
        ->assertForbidden();
});

it('accepts documentation media up to 100 MB and refuses past it', function () {
    Storage::fake('public');
    $notebook = Notebook::factory()->create();
    $page = notebookPage($notebook);

    $this->actingAs(docsAdmin())
        ->post(route('notebooks.pages.media', [$notebook, $page]), [
            'file' => UploadedFile::fake()->create('manual.pdf', 90 * 1024, 'application/pdf'),
        ])
        ->assertOk()
        ->assertJson(['success' => 1]);

    $this->actingAs(docsAdmin())
        ->postJson(route('notebooks.pages.media', [$notebook, $page]), [
            'file' => UploadedFile::fake()->create('grande.pdf', 100 * 1024 + 1, 'application/pdf'),
        ])
        ->assertStatus(422);

    // A fake upload is empty on disk, so Spatie's own ceiling never fires in a
    // test — this is what keeps it from sitting below the request's rule, where
    // an accepted upload would die inside the library as a 500.
    expect(config('media-library.max_file_size'))->toBeGreaterThanOrEqual(100 * 1024 * 1024);
});

it('rejects a media upload with neither file nor url', function () {
    // Pasting an image from an external site sends `url`; upload sends `file`.
    // With neither, the reciprocal `required_without` rule blocks with a 422.
    $notebook = Notebook::factory()->create();
    $page = notebookPage($notebook);

    $this->actingAs(docsAdmin())
        ->postJson(route('notebooks.pages.media', [$notebook, $page]), [])
        ->assertStatus(422)
        ->assertJson(['type' => 'warning']);
});

it('rejects an external image url that is not http(s)', function () {
    $notebook = Notebook::factory()->create();
    $page = notebookPage($notebook);

    $this->actingAs(docsAdmin())
        ->postJson(route('notebooks.pages.media', [$notebook, $page]), [
            'url' => 'ftp://example.com/x.png',
        ])
        ->assertStatus(422)
        ->assertJson(['type' => 'warning']);
});

it('rejects a paste-image-url pointing at a private/loopback/link-local address', function (string $url) {
    // Blocked by App\Rules\PublicUrl before the controller ever calls
    // addMediaFromUrl() — no outbound request happens for any of these.
    $notebook = Notebook::factory()->create();
    $page = notebookPage($notebook);

    $this->actingAs(docsAdmin())
        ->postJson(route('notebooks.pages.media', [$notebook, $page]), ['url' => $url])
        ->assertStatus(422)
        ->assertJson(['type' => 'warning']);

    expect($page->fresh()->getMedia('docs'))->toHaveCount(0);
})->with([
    'loopback'                    => 'http://127.0.0.1/x.png',
    'link-local / cloud metadata' => 'http://169.254.169.254/latest/meta-data/',
    'private RFC1918'             => 'http://10.0.0.5/x.png',
    'IPv6 loopback'               => 'http://[::1]/x.png',
]);

/*
|--------------------------------------------------------------------------
| GitbookRenderer — extended notation
|--------------------------------------------------------------------------
*/

it('renders gitbook notation to html-content markup', function () {
    $md = <<<'MD'
    # Título

    {% hint style="warning" %}
    Cuidado **aqui**.
    {% endhint %}

    | A | B |
    | - | - |
    | 1 | 2 |

    {% tabs %}
    {% tab title="Um" %}
    Conteúdo um.
    {% endtab %}
    {% tab title="Dois" %}
    Conteúdo dois.
    {% endtab %}
    {% endtabs %}

    ***
    MD;

    $html = app(GitbookRenderer::class)->render($md);

    expect($html)
        ->toContain('<h1>Título')
        ->toContain('heading-permalink')
        ->toContain('data-callout="warning"')
        ->toContain('<strong>aqui</strong>')
        ->toContain('<table>')
        ->toContain('data-ak-tabs=')
        ->toContain('<hr />');
});

it('gives every table its own horizontal scroller', function () {
    // A table is the one block whose min-content width can exceed the width it
    // was given — `width: 100%` does not bind it — so without this a wide one
    // painted over the "Nesta página" rail beside it instead of clipping.
    $html = app(GitbookRenderer::class)->render("| A | B |\n| - | - |\n| 1 | 2 |");

    expect($html)
        ->toContain('<div class="ak-table-scroll" tabindex="0"><table>')
        ->toContain('</table></div>');
});

it('leaves no line between an active tab and its panel', function () {
    $html = app(GitbookRenderer::class)->render(<<<'MD'
    {% tabs %}
    {% tab title="Um" %}
    Conteudo um.
    {% endtab %}
    {% tab title="Dois" %}
    Conteudo dois.
    {% endtab %}
    {% endtabs %}
    MD);

    // What makes an open tab read as open: the rail is the row's inset shadow,
    // painted under the tabs, so the active tab's own background covers it,
    // and the panel does not draw a second line of its own below it. A
    // `border-b` rail plus `-mb-px` cannot work once the row scrolls: the
    // scroller clips the overlapping pixel.
    expect($html)
        ->toContain('shadow-[inset_0_-1px_0_var(--color-line)]')                           // the rail
        ->toContain('rounded-b-md border border-t-0 border-line')                          // the panel doesn't redraw it
        ->not->toContain('-mb-px')
        ->not->toContain('border-b-surface');                                              // a border the tab doesn't have

    // And the state the client swaps to on a click has to agree with the state
    // the server rendered — they are the same two lists (TAB_*_CLASSES).
    expect($html)->toContain('&quot;activeClasses&quot;:[&quot;bg-surface&quot;,&quot;text-ink&quot;,&quot;border-line&quot;]');
});

it('keeps many tabs on one scrolling row instead of wrapping them', function () {
    $tabs = collect(range(1, 12))->map(fn (int $n): string => "{% tab title=\"Aba numero {$n}\" %}\nConteudo {$n}.\n{% endtab %}")->implode("\n");
    $html = app(GitbookRenderer::class)->render("{% tabs %}\n{$tabs}\n{% endtabs %}");

    // Wrapped, the second line of tabs sat on no rail and lost its alignment.
    expect($html)
        ->toContain('role="tablist" class="flex min-w-0 flex-1 gap-1 overflow-x-auto"')
        ->not->toContain('flex-wrap')
        ->toContain('shrink-0 whitespace-nowrap')
        // docs-tabs.js shows the arrows only when the row is cut off.
        ->toContain('data-ak-doc-tabs-scroll="-1"')
        ->toContain('data-ak-doc-tabs-scroll="1"');
});

it('gives every tab an address that survives a group added above it', function () {
    $group = <<<'MD'
    {% tabs %}
    {% tab title="Request" %}
    Pedido.
    {% endtab %}
    {% tab title="Resposta de Sucesso" %}
    Ok.
    {% endtab %}
    {% endtabs %}
    MD;

    $html = app(GitbookRenderer::class)->render($group . "\n\n" . $group);

    // The title as a slug, numbered from its second appearance on the page.
    expect($html)
        ->toContain('id="aba-request"')
        ->toContain('id="aba-resposta-de-sucesso"')
        ->toContain('id="aba-request-2"')
        ->toContain('id="aba-resposta-de-sucesso-2"')
        ->toContain('data-ak-doc-tab-link');

    // Each tab names its panel and each panel its tab: how docs-tabs.js opens
    // the tabs around a heading someone linked to.
    expect($html)->toMatch('/role="tab" id="aba-request"[^>]*aria-controls="(ak-doc-tab-\d+-0)"/');
    preg_match('/role="tab" id="aba-request"[^>]*aria-controls="(ak-doc-tab-\d+-0)"/', $html, $m);
    expect($html)->toContain('id="' . $m[1] . '" role="tabpanel" aria-labelledby="aba-request"');

    // A fresh render starts counting again: the address is the text's, not the
    // renderer instance's.
    expect(app(GitbookRenderer::class)->render($group))->toContain('id="aba-request"')->not->toContain('aba-request-2');
    $renderer = app(GitbookRenderer::class);
    $renderer->render($group);
    expect($renderer->render($group))->not->toContain('aba-request-2');
});

it('renders an outline heroicon badge in hints, with a per-style default and an author override', function () {
    $default = app(GitbookRenderer::class)->render("{% hint style=\"info\" %}\nOi\n{% endhint %}");
    $override = app(GitbookRenderer::class)->render("{% hint style=\"info\" icon=\"fire\" %}\nOi\n{% endhint %}");
    $bogus = app(GitbookRenderer::class)->render("{% hint style=\"info\" icon=\"nao-existe\" %}\nOi\n{% endhint %}");

    // The icon badge is emitted as inline SVG (no longer an emoji in CSS ::before).
    expect($default)
        ->toContain('<span class="callout-icon"')
        ->toContain('<svg');

    // An icon chosen by the author changes the SVG; an invalid name falls back to the style's default.
    expect($override)->not->toBe($default);
    expect($bogus)->toBe($default);
});

it('renders url embeds as responsive iframes', function () {
    $md = "{% embed url=\"https://www.youtube.com/watch?v=abc123\" %}\n\n{% embed url=\"https://www.figma.com/file/xyz/Design\" %}";

    $html = app(GitbookRenderer::class)->render($md);

    expect($html)
        ->toContain('ak-embed--youtube')
        ->toContain('https://www.youtube.com/embed/abc123')
        ->toContain('ak-embed--figma')
        ->toContain('figma.com/embed');
});

it('falls back to a link for unsupported embed urls', function () {
    $html = app(GitbookRenderer::class)->render('{% embed url="https://example.com/thing" %}');

    expect($html)
        ->toContain('href="https://example.com/thing"')
        ->not->toContain('ak-embed');
});

it('renders nothing for empty documentation', function () {
    expect(app(GitbookRenderer::class)->render(null))->toBe('')
        ->and(app(GitbookRenderer::class)->render('   '))->toBe('');
});

/*
|--------------------------------------------------------------------------
| Sub-page navigation — what GitBook draws for a parent page
|--------------------------------------------------------------------------
*/

it('lists a page\'s sub-pages as navigation cards', function () {
    $notebook = Notebook::factory()->create();
    $parent = notebookPage($notebook, '# Seção');
    $parent->update(['title' => 'Camada Raw']);
    $child = DocumentationPage::factory()->childOf($parent)->create(['title' => 'Material', 'documentation' => '# M']);

    $response = $this->actingAs(docsAdmin())
        ->get(route('notebooks.pages.edit', [$notebook, $parent]))
        ->assertOk();

    expect($response->getContent())
        ->toContain('aria-label="Sub-páginas"')
        ->toContain('Nesta seção')
        ->toContain(route('notebooks.pages.edit', [$notebook, $child]));
});

it('draws no sub-page block on a page that has none', function () {
    $notebook = Notebook::factory()->create();
    $page = notebookPage($notebook, '# Folha');

    $this->actingAs(docsAdmin())
        ->get(route('notebooks.pages.edit', [$notebook, $page]))
        ->assertOk()
        ->assertDontSee('aria-label="Sub-páginas"', escape: false);
});

it('does not call an empty parent page undocumented when it has sub-pages', function () {
    // A GitBook parent is usually just its own title — the children ARE the
    // content. Printing "nothing here yet" above a list of them is a lie, and
    // it is the state most of the imported corpus lands in.
    $notebook = Notebook::factory()->create();
    $parent = notebookPage($notebook, null);
    DocumentationPage::factory()->childOf($parent)->create(['title' => 'Material']);

    $this->actingAs(User::factory()->create()) // viewer: sees the read-only branch
        ->get(route('notebooks.pages.edit', [$notebook, $parent]))
        ->assertOk()
        ->assertDontSee('Nenhuma documentação cadastrada')
        ->assertSee('Nesta seção');
});

it('still says a page is undocumented when it has neither text nor sub-pages', function () {
    $notebook = Notebook::factory()->create();
    $page = notebookPage($notebook, null);

    $this->actingAs(User::factory()->create())
        ->get(route('notebooks.pages.edit', [$notebook, $page]))
        ->assertOk()
        ->assertSee('Nenhuma documentação cadastrada');
});

it('collapses the authenticated rail to the branch being edited', function () {
    $notebook = Notebook::factory()->create();
    $open = notebookPage($notebook, '# A');
    $open->update(['title' => 'Aberta']);
    $child = DocumentationPage::factory()->childOf($open)->create(['title' => 'Filha visível']);
    $shut = notebookPage($notebook, '# B');
    $shut->update(['title' => 'Fechada']);
    $hidden = DocumentationPage::factory()->childOf($shut)->create(['title' => 'Filha escondida']);

    $content = $this->actingAs(docsAdmin())
        ->get(route('notebooks.pages.edit', [$notebook, $open]))
        ->assertOk()
        ->getContent();

    expect($content)->toMatch('/data-page-id="' . $child->id . '"(?![^>]*\\bhidden\\b)/')
        ->and($content)->toMatch('/data-page-id="' . $hidden->id . '"[^>]*\\bhidden\\b/');
});

it('prints a leftover diagram citation as text, since the dialect no longer has one', function () {
    // `{% diagram %}` left with the topology drawings; the deploy refuses to
    // run while a page still carries one, so this is only ever a paste.
    $html = app(GitbookRenderer::class)->render("Antes.\n\n{% diagram slug=\"fluxo\" %}\n\nDepois.");

    expect($html)->toContain('Antes.')->toContain('Depois.')->not->toContain('ak-doc-diagram');
});

it('renders a link inside a hint, and keeps it through a save', function () {
    // The chain was always able to STORE and RENDER a link in a callout — both
    // ends of the Markdown round trip carry one, and the tool's `sanitize`
    // allows `a: {href: true}`. What was missing was the inline toolbar inside
    // the block, so nobody could create one; this is the half a test can hold.
    $page = DocumentationPage::factory()->for(Notebook::factory())->create();
    $markdown = "{% hint style=\"warning\" %}\n"
        . "Veja o [runbook](https://x.leomadeiras.com.br/r) antes de **reprocessar**.\n"
        . "{% endhint %}\n";

    $this->actingAs(docsAdmin())
        ->patchJson(route('notebooks.pages.update', [$page->notebook, $page]), ['documentation' => $markdown, 'base_version' => $page->fresh()->version()])
        ->assertOk();

    expect($page->fresh()->documentation)->toContain('[runbook](https://x.leomadeiras.com.br/r)');

    $html = (new GitbookRenderer)->render($page->fresh()->documentation);

    expect($html)->toContain('<a href="https://x.leomadeiras.com.br/r">runbook</a>')
        // …and it is INSIDE the callout, not floated out of it.
        ->and($html)->toMatch('#callout-body.*<a href="https://x\.leomadeiras\.com\.br/r"#s');
});
