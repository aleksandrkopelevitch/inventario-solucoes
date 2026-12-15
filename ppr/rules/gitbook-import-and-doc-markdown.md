---
description: "gitbook:import and the documentation Markdown round trip"
paths:
  - "app/Console/Commands/ImportGitbookCommand.php"
  - "app/Console/Commands/ArchiveGitbookCommand.php"
  - "app/Console/Commands/RestoreGitbookCommand.php"
  - "app/Contracts/GitbookSource.php"
  - "app/Support/Gitbook/**"
  - "app/Support/GitbookRenderer.php"
  - "app/Http/Controllers/MediaController.php"
  - "resources/js/modules/docs-markdown.js"
  - "app/Http/Requests/MoveDocumentationPageRequest.php"
  - "app/Http/Requests/MoveDocumentationPageToNotebookRequest.php"
  - "app/Http/Requests/StoreDocumentationPageRequest.php"
  - "app/Services/DocumentationPageService.php"
  - "app/Models/DocumentationPage.php"
  - "resources/views/components/documentation/pages-nav.blade.php"
---

## GitBook import — and the three "firsts" it introduced

`php artisan gitbook:import` pulls existing GitBook content into the
documentation module: one space becomes one `Notebook` ("Caderno"), each of its
pages a `DocumentationPage`. A space IS a caderno — that is what the container
swap made true, and this import is where the two models line up exactly. It used
to land in a standalone `DocumentationGroup` as a temporary holding pen, and the
reasoning behind that still holds (a space rarely maps 1:1 onto one solution, so
guessing scatters pages) — it just costs nothing now: the caderno is a
first-class home, and saying which solutions it documents is a LINK, not a move.
Pages can still be re-filed into another caderno (see "Re-filing a page" below).
`--list` discovers space ids, `--dry-run` writes nothing, `--space=`/`--all` do
the work, `--notebook=` names the caderno (`--group=` still works). Strictly
read-only against GitBook.

### `--dated`: a snapshot caderno per day, and the one thing that deletes

`--dated` names the caderno `{Space}_imported_DD_MM_YYYY`. The NAME is the whole
mechanism: `ImportGitbookSpace::notebook()` resolves a caderno by name, so the
first run of a day creates one and every later run that day lands in the same
one. "Overwrite if imported on the same day" is that naming rule and not a
second code path — which is also why this is a flag on the existing command
rather than a command of its own: the tree walk, the assets, the retries and the
reporting are the same work, and the difference really is one string.

Four things it is easy to get wrong:

- **It is the ONLY mode that removes a page.** A page the caderno holds that the
  space no longer has is deleted, because a dated caderno claims to be that
  space on that date and a leftover makes it a lie — a second same-day run has
  to end where a from-scratch import would. Scoped strictly to the flag: the
  ordinary import never deletes, since its caderno is somewhere people also
  write by hand, and a page they added there is not a leftover.
- **What is removed is COUNTED and printed** (`GitbookImportReport::$removed` →
  "Pages removed (no longer in the space)"). The one destructive thing the
  import does must never be silent.
- **Pruning walks the FLAT leftovers**, relying on the documented no-op: a
  subpage taken out with its parent earlier in the walk deletes a second time
  against 0 rows (`DocumentationPage::booted()`). So the reported count is
  pages, not roots, and the walk needs no ordering of its own.
- **`--dated` and `--notebook` are refused together**, since both name the
  caderno; whichever lost would be a flag the operator passed and the run
  ignored. `--dated` and `--all` DO compose — the name is derived per space.
  A dated `--dry-run` prints the name it would write to, which is the only part
  of the flag a dry run can check.

Verified against the live API 2026-09-02 (`Integrações Cobmais`, 7 pages, 4
assets): first run created the dated caderno, a stray page plus its subpage
added by hand were removed on the second run the same day and reported as 2.

### The archive: a `.zip` per space, and why a restore is not a second import

`gitbook:archive` writes one self-contained `.zip` per space and
`gitbook:restore` reads it back with no network at all. It exists because the
import writes into a database people edit, and the thing somebody needs in two
years — when the spaces are gone and the token is revoked — is a FILE.

**`GitbookSource` is the whole design.** The import asks exactly four questions
(space title, page tree, one page's Markdown, the file list), so that list
became an interface with two implementations: `GitbookClient` (live) and
`GitbookArchive` (a zip). `gitbook:restore` rebinds the container and resolves
the ordinary `ImportGitbookSpace`. So a restore inherits every hard-won
behaviour above — the `MAX_DEPTH` clamp, `group` → empty section page, matching
by title so a re-run updates instead of duplicating, the `/files/{id}` rewrite —
rather than being a second import that drifts from the first. A behaviour that
existed in one and not the other would be a bug in both, and the day the archive
matters is the day nobody can compare them against the source.

Four decisions worth keeping:

- **It stores GitBook's answers verbatim, not this app's reading of them.** The
  Markdown inside is the raw dialect, pre-normalizer. The archive is a backup of
  GITBOOK, so it has to survive this app changing its mind; every normalizer fix
  was found against a real page, and an archive of pre-normalized text could
  never benefit from the next one — it would freeze today's bugs as the record.
  The ONE exception is `assets/index.json`, resolved at archive time on purpose:
  an absolute CDN URL and a cross-space `/spaces/{other}/files/{id}` both need a
  request to become bytes, and an archive that only restores while the source is
  still up is not a backup. A test asserts the restore under
  `Http::preventStrayRequests()`.
- **It archives files NOBODY references.** The import chases only what a page
  embeds, which is right for an import and wrong for a backup: that is a backup
  shaped by today's parser. Found on the first real archive — a `{% openapi %}`
  block, which the normalizer deliberately down-converts to a callout naming the
  file rather than rendering it, so the spec was cited in prose and matched no
  asset pattern. Its bytes were about to be lost for the exact reason this
  command exists. The sweep is `collect('/files/' . $id)` over the whole file
  list, and `assets_referenced` in the manifest keeps the two numbers apart.
- **Dedupe is keyed on ATTEMPT, not on success.** The unreferenced sweep
  re-visits everything the page walk touched, so recording only what worked
  downloaded a failing asset twice and reported it twice.
- **A format version it does not know is REFUSED, not half-read.** The half that
  came across would look like a complete restore, which is the one thing a
  backup must never do.

Two facts about the corpus that are easy to misread as bugs:

- **GitBook's CDN serves a transformed image** (`Vary: accept`). The same asset
  legitimately comes back with different bytes once they optimise it on their
  side — measured: 255,533 → 141,551 for one PNG between two runs minutes apart,
  identical across every `Accept` afterwards. The pre-optimisation original is
  not reachable through the documented API, so what is archived is what
  `downloadURL` returns, which is also exactly what the import already stored.
  `index.json` records each asset's `bytes` and `sha256` so a re-archive can say
  what changed and a restore can be CHECKED rather than trusted.
- **An existing archive is skipped unless `--force`.** Dozens of spaces and
  hundreds of downloads over somebody else's API — re-running after a failure
  must not pay again for what already worked.

### In production it MUST run as `www-data` — root breaks the assets, silently

```bash
sudo -u www-data php artisan gitbook:import --space=<id>
```

Production sets `MEDIA_DISK=local`, so re-hosted assets land on the PRIVATE
disk (`storage/app/private`), and Flysystem creates a private directory at
`0700` with the file inside at `0644`. Run the import as root and every media
directory ends up `drwx------ root:root`, which php-fpm — `www-data` — cannot
even traverse. The failure has no symptom anywhere it would be noticed:

- the download really happened (the bytes are on disk, the `media` row exists,
  `getPath()` resolves) and the command reports "Assets re-hosted: 300";
- `MediaController::show()` serves `response()->file($media->getPath())`, so
  every `/files/{id}` — internal and public-docs alike — answers permission
  denied on a file that is demonstrably there;
- and the same `0700` is CORRECT for everything uploaded through the app,
  because there the owner already is `www-data`. So the directory listing is
  the tell: the rows that work and the rows that don't have identical modes and
  different owners.

Real incident, 2026-09-25, importing "Dados • BigQuery • GCP" on the droplet:
150 pages, 300 assets, 0 missing on disk, all 300 unreachable. The ownership
split said it outright — `300 drwx------ root:root` beside
`33 drwx------ www-data:www-data`.

It is not specific to this command, only worst here (nothing else writes
hundreds of files). Any artisan run as root also leaves `storage/framework/views`
and `bootstrap/cache` root-owned, where `www-data` can still READ but can no
longer rewrite. The next deploy's hand-over (`$handOver` in `Envoy.blade.php`)
gives `root:root` files back to www-data, but until then the app is broken. The
repair by hand is `cd` into the app folder and
`chown -R --from=root:root www-data:www-data .`; the prevention is the
`sudo -u www-data` above.

Worth knowing when diagnosing this class of bug: `MediaController` serves an
absolute path, so the `public/storage` symlink is irrelevant and
`storage:link` fixes nothing here. Check the OWNER of the media directory
before anything else.

### The space's shape comes across, clamped at `MAX_DEPTH`

`GitbookPageTree` reproduces GitBook's nesting instead of flattening it, and
three decisions in there are worth knowing before touching it:

- **A `group` becomes a page with no content.** It is pure structure in GitBook
  (a sidebar heading), but its children need something to hang from, and an
  empty page is exactly how it reads. Counted separately (`sections()`) so it
  doesn't inflate the page count, and its `documentation` is never written —
  not even set to null on a re-run — so notes a person adds to a section page
  survive re-imports, since GitBook has no content there to overwrite them with.
- **Deeper than the cap collapses into the title, and is counted.** GitBook
  nests to any depth; below `DocumentationPage::MAX_DEPTH` a node hangs off the
  deepest ancestor that can still hold children and takes the skipped ancestry
  as a prefix ("Requisitos › Hardware › Disco"). `collapsed()` reports how many,
  and the command warns with that number — an import that says nothing would
  imply the whole shape came across. **`MAX_DEPTH` was raised from 3 to 5
  because of this corpus** (surveyed 2026-08-26): 2 of its 38 spaces nest to
  exactly five, and at three levels 86 of 629 rows collapsed. At five the whole
  corpus comes across losslessly — worth re-measuring before changing the cap
  again, the survey is a read-only walk of `pageTree()` per space.
- **`--flat` still exists** and is the old behaviour, whole: every page a root,
  full ancestry in the title, groups contributing only theirs. Worth keeping for
  a space so deep that nesting only moves the truncation around.

### A GitBook parent page is usually EMPTY — the app has to draw the children

GitBook renders a page's sub-pages as navigation cards in its own UI, so an
author writing there never puts links in the body. Imported literally, those
pages arrive as a title and nothing else: `# DM - Dados Mestres`, 20 characters,
three children. Measured on the two spaces kept after the 2026-08-27 wipe: **26
parent pages, 16 of them with no text of their own.**

`x-documentation.child-pages` is what replaces that UI — rendered beside the
Markdown by `NotebookPageController::edit()` and `PublicDocumentationController`,
never written into `documentation`. Two consequences worth keeping:

- **It is navigation, not content.** Putting the links in the body would mean
  the editor could save a stale copy of the tree, and a move would silently
  invalidate them. It is computed per render instead (`children()->get()`).
- **A page with no text but WITH children is not undocumented.** Both readers
  suppress "Nenhuma documentação cadastrada ainda." in that case — the cards ARE
  the content. Print both and the screen contradicts itself on 16 of 26 pages.

Note also that a manual index someone DID write in GitBook is not portable:
"Catalogo de Dags - Airflow" links its children as
`[Introdução](/pages/eb6d4378…)`, GitBook's internal page-id path. Those don't
resolve in this app and are left as-is — the same accepted limitation as the
`Link Gitbook:` citations below.

### A re-run is also the migration

A page is matched inside the caderno by title, and one of the titles tried is
`GitbookPage::origin()` — the legacy flattened string ("Começando › Instalação")
that the pre-nesting import wrote. So re-importing a space that came in flat
**renames its pages down to their bare titles and hangs them off each other in
place**, instead of importing a second copy beside the first. There is no
separate data migration for the 613 pages already imported; the re-run is it.

Three details that make that work, each easy to break:

- **Match order is specific → legacy → loose**: (title AND parent), then the
  legacy flattened title, then the title anywhere in the caderno. Matched rows are
  claimed and leave the working set, which is what keeps two identically-named
  GitBook pages (or two sections named the same) from collapsing into one.
- **Slugs deliberately don't follow the rename.** A page's URL stays stable —
  the same rule the rest of the module keeps — so a re-shaped page keeps the
  slug built from its old prefixed title. That is intentional, not an oversight.
- **`position` is per sibling list**, one counter per parent, because that is
  what `position` means since the tree gained depth (`ppr/rules/cadernos-notebooks.md`). One counter for the whole space would scramble every level.

It is worth knowing this module exists for three reasons beyond GitBook:

- **It was the first external HTTP client** — see the macro above. There are
  others now (`Http::digibeeDocs()`, the Digibee monitor client).
- **It was the first `app/Console/Commands/`.** `ImportGitbookCommand` was
  the only artisan command for a while; there are many now, and
  `routes/console.php` carries the schedule.
- **It was the first `app/Exceptions/`.** `GitbookApiException` is
  self-contained (it authors its own operator-facing message — see
  `ppr/rules/errors-and-json-responses.md`) and is CAUGHT by the command rather than left to bubble — a stack
  trace tells an operator nothing the message doesn't. That is the exception to
  "never try/catch"; it applies to controllers, where exceptions must reach the
  central handler.

### Anything that WRITES documentation Markdown must emit this app's exact dialect

The real lesson of the import, and it applies to every future feature that
generates documentation content programmatically (the AI assist drafts already
do): the `documentation` column's dialect is narrower than it looks, and every
way of missing it **fails silently** — the page saves, and the construct shows
up as literal `{% … %}` text on screen, or quietly disappears from the editor.

- **Only four of these `{% %}` constructs come from GitBook** — `hint`,
  `tabs`/`tab`, `file`, `embed` — and one more is ours: `secret` (a protected
  value, the only INLINE one — see `ppr/rules/cadernos-notebooks.md`).
  (Since then: `cards` and `uml`, each with its own rule file; `uml`'s
  body is JSON, carried verbatim — `ppr/rules/doc-uml.md`. A `diagram`
  citation existed until 2026-11-27, when the topology drawings were removed,
  and `scene` until 2026-12-03, when the animated scenes were.) They are
  parsed TWICE, by `App\Support\GitbookRenderer` (read-only render) and by
  `resources/js/modules/docs-markdown.js` (the editor), with near-duplicate
  regexes that must stay in step — `secret` in the INLINE halves of both
  (`renderLockedSecret`/`inlineToMd`), never in the line-anchored ones. One more
  construct is not a `{% %}` block at all, and so is parsed by neither: an
  internal link, `[texto](page:{slug}#ancora)` — an ordinary Markdown link whose
  destination `GitbookRenderer::resolvePageLinks()` resolves per reader (§
  Cadernos in AGENTS.md). Anything that GENERATES Markdown must never invent one
  of those slugs; a slug the caderno lacks renders as text with no link at all.
- **Those regexes accept ONE attribute and nothing more.** The editor matches
  `^\{%\s*embed\s+url="([^"]*)"\s*%\}$`, so GitBook's perfectly valid
  `{% embed url="…" fullWidth="false" %}` matches neither parser. Strip extras.
- **An image is only recognised as `<figure>`/`<img>` at the START of a line**,
  never as `![alt](url)` — `docs-markdown.js`'s `parseLines` has no case for
  Markdown image syntax, so one becomes a paragraph of literal text in the
  editor. Emit the single-line
  `<figure><img src="…" alt="…"><figcaption>…</figcaption></figure>` form, and
  note the figure must be on ONE line (a multi-line one, or a
  `<figcaption><p>…</p></figcaption>`, doesn't parse).
- **Never leave a remote URL in `documentation`.** Embedded media belongs in
  the page's own `docs` collection, referenced as `/files/{id}` — otherwise the
  content is made of hotlinks that break when the source goes away.
  `MediaController::show()` authorizes on the media's COLLECTION only, so media
  keeps working when its page moves caderno.
- **`/files/{id}` is also GitBook's own path shape, and that collision is the
  nastiest thing in this whole import.** GitBook writes an embedded asset as
  `/files/{gitbookFileId}` (`/files/A4QijPsDvYEfSb14PQso`), which is byte-for-byte
  the shape this app serves its own media on. Passed through, it produces a page
  whose markup is flawless and whose every image 404s against our own
  `files.show` with an id belonging to another system — and an import that
  cheerfully reports "0 assets re-hosted". The first real import was exactly
  this: 20 references, none of them absolute URLs, nothing downloaded. The ids
  are resolvable only through `GET /spaces/{id}/content/files`
  (`GitbookClient::files()`), which is where the real `downloadURL` lives; a
  `/files/{digits}` reference is left alone, since a numeric id is one of ours
  from a previous import of the same page.
- **The same reference shows up a THIRD way: a plain `<a href="/files/{id}">`**
  — a document LINKED from running text or a table cell, never wrapped in an
  `<img>` or a `{% file %}` block. Found for real in a "Sprints" table that
  linked ~75 documents this way, none of them even attempted (no warning, no
  failure — the regex simply had no case for an anchor). And when GitBook has
  no display name for a link, it falls back to showing the raw path AS the
  visible text too (`<a href="/files/{id}">/files/{id}</a>`), so the href alone
  resolving correctly still leaves a foreign id sitting in the reader's face —
  fixed by re-checking, after the main pass, for any anchor text that exactly
  mirrors its own original reference. A REAL display name
  (`>Checklist.pdf</a>`) is never touched — the check is exact-match against
  the untouched original value, not "any anchor near a rewritten href".

Two more shapes, both found by auditing the real corpus (613 pages across 38
spaces) rather than by reading GitBook's docs — which describe neither:

- **`file` and `embed` are self-closing here, but GitBook also has a PAIRED
  form** whose body is a caption (`{% file src="…" %}Legenda{% endfile %}`) —
  11 of 408 files and 7 of 23 embeds in that corpus. Re-emitting the closer
  prints a literal `{% endfile %}` on the page. `hint` and `tabs`/`tab` really
  are paired; those keep their closers.
- **Notation cannot live inside a blockquote.** Both parsers are line-anchored
  (`^\{%`), so `> {% code … %}` is unreachable in this dialect at any nesting.
  The normalizer strips the quote marker and does not re-apply it, so the
  construct works at top level instead of being printed as text inside a quote
  that kept its styling.

`App\Support\Gitbook\GitbookMarkdownNormalizer` is where all of the above is
encoded, with a down-converter for the GitBook constructs this app never learned
(`content-ref`, `stepper`, `columns`, `code`) and a visible PT-BR callout for
what can't be converted honestly (`include`, `openapi`). Reuse it rather than
re-deriving the rules.

Worth knowing before planning an import: that corpus is ~613 pages with 459
`<figure>`s and ~402 remote asset references, so a full run is roughly 613
markdown requests plus 400 downloads. `--dry-run` does NOT exercise any of the
above — it returns after walking the page tree, before fetching a single page's
markdown.

One more thing about the import itself (re-running is covered above): it
deliberately has **no wrapping transaction** — it is hundreds of HTTP requests,
and a half-finished import that can be re-run beats one that rolls back an hour
of downloads because page 180 failed. Media is cleared before re-adding, so a
re-import doesn't accumulate orphans; a section page is skipped entirely there,
having no content to re-fetch.

A related but genuinely OUT-of-scope shape, found in the same corpus: a prose
line an author wrote themselves, `Link Gitbook: [texto](https://app.gitbook.com/o/…/s/…)`
— a citation to the page's own GitBook web UI, not an embedded asset. There is
nothing to re-host (it's a link to a page, not a file) and no reliable way to
remap it to an equivalent page in this app, so it is left as-is and will go
stale once the space is retired from GitBook — an accepted limitation of the
migration, not a defect to chase.

When you need a GitBook API fact, read `https://api.gitbook.com/openapi.json`
(fetches fine, ~1.6MB). Their documentation site 404s or returns "query us with
`?ask=`" stubs, and search summaries about it were wrong in both directions.

### The editor's INLINE rules must agree with commonmark, because the reader is commonmark

`docs-markdown.js`'s `inlineToHtml()` / `inlineToMd()` are the other half of a
round trip whose reading end is `GitbookRenderer` → league/commonmark (GFM).
So CommonMark's delimiter rules are not one opinion about Markdown here: they
are what the published page does. Every place these two disagreed produced the
same shape of bug — the editor showed one document, the reading screen showed
another, and the editor's version is the one the next save wrote back.

The four that were live until 2026-09-25, all found by diffing the two against
each other rather than by reading the code:

- **`** texto **` is four literal asterisks.** A run does not open before a
  space or close after one. Double-clicking a word hands every browser
  `<b>texto </b>`, so serializing it verbatim was the most ORDINARY way to bold
  something in a callout, and it published the asterisks. `emphasis()` hoists
  the whitespace outside the delimiters on the way out; the parse side applies
  the same flanking rule, which is also what stops `2 * 3 * 4` becoming italic.
- **`_` never opens or closes inside a word.** `solution_id` is a word in this
  corpus, not emphasis. Two of them on one line — `**solution_id** e
  **user_id**` — produced `<b>solution<i>id</b> … <b>user</i>id</b>`: crossed
  tags the browser then repaired into something nobody wrote, which is where
  "bold in a callout misbehaves" actually came from.
- **`**…**` may contain a lone `*`.** Without that, `**bold com *itálico*
  dentro**` showed its own asterisks.
- **A link's DESTINATION is a literal.** It is pulled out before the emphasis
  rules run, exactly as a code span and a `{% secret %}` already were, because
  `_` and `*` are ordinary characters in a path — `…/wiki/a_b_c` was being
  rewritten as `…/wiki/a<i>b</i>c`, a link that still read correctly in the
  editor and led nowhere. Serializing wraps a destination in `<…>` when it
  carries whitespace or a parenthesis the parser cannot pair off.

The cheap way to check a change here: run the same strings through
`GithubFlavoredMarkdownConverter` and through `inlineToHtml` (which is pure
string work — no DOM, so it runs in plain node) and compare. Disagreement is
the bug, whichever side looks more reasonable.

Two further notes on that round trip: `  \n` is Markdown's hard line break and
is what a hint's Enter (`docs-tools/hint.js` inserts a `<br>`) becomes, so
neither end may trim it away; and a block tool that declares `sanitize.text` as
an OBJECT has the inline tools' own configs merged into it by Editor.js — which
is why `span.ak-secret-mark` survives inside a hint, and why that stops being
true the moment a tool loses `inlineToolbar: true`.

### Re-filing a page: moving a DocumentationPage to another caderno

`notebooks.pages.notebook` (PATCH) moves a page under a different `Notebook` —
the other half of the import, and the only way content leaves the caderno a
space landed in. Not to be confused with `notebooks.pages.move`, which moves a
page WITHIN its caderno — `up`/`down` among its siblings, `in`/`out` one level
at a time; they are two different endpoints with two different requests
(`MoveDocumentationPageToNotebookRequest` vs `MoveDocumentationPageRequest`).

Six things about it that are easy to get wrong:

- **It answers with `redirect`, not an updatable slot.** Every other rail action
  either stays put (reorder → `PagesNav::slot()`) or renames in place; a caderno
  move changes the page's URL, so swapping the rail would leave the browser on a
  URL where that page no longer exists.
- **Two authorizations, and only one of them is the request's.** The FormRequest
  authorizes the SOURCE (the route model). The destination is a different record
  with its own policy, and a failure there must be a **403, not a 422** — so the
  controller resolves `$request->destination()` and calls
  `authorize('update', …)` on it. Don't fold that into a validation rule.
- **`notebook_id` is not in `$fillable`** (see AGENTS.md § Security), so
  `DocumentationPageService::moveToNotebook()` uses
  `$page->notebook()->associate($destination)` — never `update()`, which would
  either be silently discarded or force widening mass assignment.
- **The slug is re-checked against the destination**, because it is unique per
  caderno, not globally (`unique(notebook_id, slug)`). It is kept when free
  there and suffixed when not; `position` always goes to the end of the
  destination.
- **A nesting is never left straddling two cadernos.** A move has to resolve
  the other half of it: a page with subpages takes its WHOLE subtree along
  (grandchildren included — moving one level would leave the rest filed under a
  caderno they were never in), and a SUBPAGE moved on its own lands as a
  top-level page, since its parent stayed behind. Slugs are re-checked against
  the destination depth-first, parents before children.
- **`destinationsFor()` is called ONCE per rail, not per row.** It queries every
  caderno; per-row would be a query per page in the sidebar. Its OPTIONS are
  rendered once too, in a `<template data-ak-docs-move-options>` that
  `docs-tree.js` copies into a row's empty select when its form opens — they
  used to be printed in every row (pages × cadernos options). It returns a FLAT
  list — it was two `<optgroup>`s ("Soluções"/"Grupos") while a destination
  could be either kind of container. The current caderno is excluded, which is
  what makes the rail hide the "Mover para…" entry when there is nowhere to go.

Embedded media needs nothing: it belongs to the page and `MediaController` gates
on the collection name, so `/files/{id}` keeps resolving after the move.
