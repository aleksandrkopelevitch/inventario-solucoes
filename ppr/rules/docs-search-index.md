---
description: "The documentation search index, its ⌘K palette, the /docs global index, documentation:search-warm"
paths:
  - "app/Services/DocumentationSearchService.php"
  - "app/View/Components/Documentation/**"
  - "resources/js/modules/docs-search.js"
  - "resources/views/components/documentation/search-*.blade.php"
  - "app/Http/Controllers/KnowledgeBaseController.php"
  - "app/Console/Commands/WarmDocumentationSearchCommand.php"
---

### Public documentation search — the corpus is an INDEX, not a query

`/public-docs/{token}/search` backs the search panel on the magic-link
documentation (`docs-search.js` + `x-documentation.search-panel`). It is the
one place the documentation is treated as a queryable dataset rather than as
pages. The token resolves a `Notebook` — what gets shared is ONE caderno,
whatever it happens to be linked to, so linking a notebook to a solution
publishes nothing.

**It is a ⌘K palette (`<dialog>`), triggered from the topbar.** Its controls are
SCOPES rather than facets, and that is what makes a palette the right shell:

**`SCOPES` (`prose` / `table` / `code`) say WHERE a query looks, not what it
narrows to.** Every entry's text is bucketed into exactly those three at index
time, so a scope costs nothing at query time beyond concatenating the buckets
that are on. That is what makes the corpus interrogable: a column name lives in
tables, an env var in code, a policy in prose, and searching all three at once
buries whichever you meant. The switches live in the palette beside the field,
visible the whole time a query is. There is deliberately no second, content-tag
facet row: two rows of table/code vocabulary asking subtly different questions
was the confusing part.

Three rules the scopes carry:

- **An empty selection means everywhere, not nowhere.** Unticking the last box
  must not answer every query with silence.
- **The default is not sent.** All three on is what the server already assumes,
  so the common request stays byte-identical to the pre-scope one — and
  `inScope()` short-circuits, keeping snippets in document order.
- **`filter.scopes` has to be DECLARED in the Form Request.** `validated()`
  returns only what the rules name, so an undeclared key is dropped in silence
  and every scoped search answers as if unscoped. That is exactly how it broke
  first time round.

Two consequences of the palette worth keeping in mind:

- **The page render never touches the index.** The panel always ships a
  placeholder (`data-ak-docs-search-pending`) and `docs-search.js` fetches the
  idle results the first time the palette OPENS — not on page load either.
  Until 2026-11-12 the reader shipped the chips inline whenever the index was
  warm (`isWarm()`), and proving "warm" cost every page view a full tree walk
  with the corpus hydrated, plus an unserialize of the whole index for a panel
  most readers never open: 3 of the 5 queries and 2/3 of the time of a `/docs`
  page on the 133-page caderno. `isWarm()` still exists for
  `documentation:search-warm`'s accounting.
- The reading shell is no longer hidden during a search: a `<dialog>` renders
  in the top layer, so the documentation staying visible underneath is the
  point rather than a conflict, and nothing toggles the shell any more (the
  `data-ak-docs-search-active` marker that used to was removed on 2026-11-02).

Four things about `App\Services\DocumentationSearchService` are easy to undo by
accident:

- **The unit of a result is the SECTION, not the page.** Every H1–H3 opens an
  entry carrying that heading's own body; the page's own entry carries only the
  "lead" — whatever sits BEFORE the first heading. Every character of the corpus
  therefore belongs to exactly one entry, which is what stops a single passage
  coming back twice, once as a page and once as a heading inside it. (One
  deliberate merge: a page opening with an H1 that repeats its own title has no
  lead of its own, and that H1 *is* the page — otherwise every GitBook-imported
  page would produce two results pointing at the same place.)
- **Anchors are read out of the RENDERED HTML, never re-derived.**
  `GitbookRenderer` emits `<a class="heading-permalink" id="{slug}">`; the index
  parses those ids back out with `DOMDocument`. Re-implementing commonmark's
  slug normalizer drifts the moment two headings collide and it starts
  suffixing `-1`, and a drifted anchor fails silently — right page, wrong place.
- **Both cache layers hash CONTENT, deliberately not `updated_at`.** Timestamps
  are stored at second resolution, so a search landing in the same second as an
  edit would cache an index the edit can no longer invalidate — and with a
  multi-day TTL that staleness outlives the day it started in. The per-page key
  hashes the page's own fields; the per-container key hashes the sequence of
  page keys in tree order (so a MOVE invalidates too — it changes the
  breadcrumb of everything under it). Nothing has to remember to flush anything.
  Bump `VERSION` when the entry shape changes, or old parses survive the deploy.
- **The client receives highlight RANGES, never markup.** Results carry
  `{text, match}` segments and are rendered server-side into one updatable slot
  (`SearchResults::DOM_ID`), so a page's own text is escaped by Blade on the way
  out and there is no path from authored content to `innerHTML`. The query input
  lives OUTSIDE that slot — swapping it per keystroke would drop the caret.

### `/docs` searches every caderno at once — from ONE compact index

The knowledge base's palette has a CADERNO select ("Todos os cadernos" or one
of them) and one endpoint, `GET docs/search` (`?notebook=<slug>`; absent = all).
With a slug it is exactly the per-caderno search above. Without one it is
`DocumentationSearchService::searchAll()` over `KnowledgeBaseController::
searchableNotebooks()` — the rail's list, so the HOME caderno is left out (its
text is the landing). The magic link renders no select: its token grants one
caderno. The palette starts on the caderno being read, or on all of them on the
landing, which got the search in its top bar with this. A caderno chip (the
chip row switches from sections to cadernos in "Todos") picks that caderno in
the select too; `docs-search.js` keeps the two in step.

**It does NOT run `search()` per caderno.** Measured 2026-10-19 over the dev
corpus (45 cadernos, 622 pages, 5 MB of Markdown): that is ~350 ms and ~120 MB
per keystroke — ~170 ms proving each index fresh (`indexKey()` walks a tree and
hashes every page, per caderno) and ~200 ms unserializing 16.7 MB, because an
entry carries its text four times. What it does instead:

- **One compact index** (`globalIndex()`/`compact()`), cached as one entry: the
  text twice (the scope buckets, original and folded), rebuilt into
  `text`/`foldText` only for the hits that are scored or shown. A global
  snippet therefore reads the buckets in prose → table → code order, not in
  document order. Matching runs on the buckets (`matchesBuckets()`), which is
  the same answer, since a term never contains whitespace.
- **One query proves it fresh** (`globalKey()`): every page's id, parent,
  position, title, slug and an md5 of its text, unhydrated, plus the cadernos'
  ids, slugs and names. That is still CONTENT, never `updated_at`. The md5 is
  computed IN SQL (`App\Support\Documentation\PageTextSql`, which also
  registers `ak_md5()` on SQLite beside `Fold`'s function), so the corpus never
  leaves the database to be hashed — the per-caderno key does the same through
  `DocumentationPageService::tree(withTextHash: true)`, and `pageKey()` hashes
  title, slug and that md5 (VERSION v7). The tree every OTHER caller walks is
  `light()`: no text, `hasContent()` answered by `coalesce(col,'') <> ''`,
  which costs nothing over the bare columns (3.7 ms vs 15 ms hydrated on the
  133-page caderno) — unlike a `btrim`, which costs more than hydrating.
- **The caderno's name is in every entry's breadcrumb**, so "digibee timeout"
  finds the Digibee manual's "Timeout", not SAP's.
- **Building it has a time BUDGET** (`GLOBAL_BUILD_BUDGET`, 3 s). Indexing every
  cold caderno in one request took ~70 s, which is past any web timeout. Past
  the budget, the cold cadernos are left out and named in `pending`. The partial
  index is not cached, the slot carries `data-ak-docs-search-indexing`, and the
  palette asks again every 1.5 s while open (20 tries, then a Toast). At least
  one COLD caderno is built per request, counted rather than read off the clock:
  counting warm ones is how a request makes no progress.

Result: ~130–170 ms for all 45 cadernos with a file-like store (Redis in
production); dev's `database` cache store adds ~200 ms just moving the 10 MB
blob. `docs/search` sits before `docs/{notebook}` in the routes, and
`Notebook::RESERVED_SLUGS` refuses `search` as a caderno slug.

**`php artisan documentation:search-warm` keeps readers off the build path.**
It runs on every deploy (after `up`) and daily at 04:00. It calls `warm()` for
every caderno on `/docs` plus every one shared by magic link (same per-caderno
index), then `warmAll()` for the global index. An index that is already warm is
`Cache::touch()`ed, not rebuilt, and that part matters: the TTL (`INDEX_TTL_DAYS`)
counts from the WRITE, so an index read every day still went cold a week after
it was built. Warming must use `searchableNotebooks()` itself, because the global
key hashes that list; any other list warms an index no request reads. Measured
over the dev corpus with the file store: 9.5 s with page renders cached, 0.4 s
when everything was warm, ~95 MB peak.

Cost, measured 2026-08-26 on the largest corpus in the dev DB (132 pages /
2 MB / 111k words): ~6 s to build cold, ~50–65 ms per warm search. The cold
cost is paid once per page CONTENT, not per index rebuild, so editing one page
of a large corpus re-renders that page alone. The index is fetched on the
palette's first open, never on page render, so a visitor who does not search
never pays for it — and a build only fetches the Markdown of the pages whose
parse is NOT cached (one `whereIn` for all of them), since the tree it walks
is light.
