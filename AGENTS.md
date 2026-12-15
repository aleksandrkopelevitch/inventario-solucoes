# Inventário de Soluções — Agent Guidelines

Catalog of Leo Madeiras' solutions/integrations: solution, people and company
records, a documentation module (**cadernos** — a page tree per `Notebook`,
each linked to 0..N solutions, whose pages may carry **UML diagrams** written
into the text — sequence, class, component, deployment, use case, activity,
state, package — drawn by the app and animated once as they come into view,
whose `"solution"` bindings are where the catalog learns who talks to whom; the
animated "scenes" they replaced were retired on 2026-12-03),
an internal **knowledge base** (`/docs` — the cadernos an admin published, read
by anybody with a Leo account, most of whom arrive through Entra SSO, opening on
a home caderno's page beside a filterable rail of every caderno, with a ⌘K
palette that searches one caderno or all of them at once),
the **relationships** between solutions (on each solution's page and on a
read-only map of the ecosystem, derived from those UML diagrams plus the
interconnections people record by hand), the **Digibee context** a chat client
reads through the MCP to write a flowSpec itself (platform rules, the house
guidelines and example pipelines kept in a caderno, the connector reference,
and the validator — the in-app Especialista em Integrações that generated,
deployed and tested pipelines was removed on 2026-12-03), production
**Digibee logs** read live through the MCP with a session an admin sends from
their own browser ("Sessão Digibee"; Integrations module), the
**"Monitoramento Digibee"** dashboards — **Split Fiscal** (`/split-fiscal`, the
SAP ⇄ Digibee ⇄ PromobERP pipelines drawn for non-technical readers, from a
local copy synced every five minutes; any Leo account, and a magic link for
people outside Leo) and **SVL ⇄ ERP** (`/svl-erp`, the sales-order RFCs between
the SVL and the ERP, the same board; any Leo account) and **E-Commerce / VTEX**
(`/vtex`, the VTEX store's orders, customers, stock and price with the SAP; any
Leo account; all three read through the MCP too), a **proactive watch**
("Acompanhamento", `/watch` — iSol reads the cadernos every night and keeps a board
of open tasks, missing owners, expirations and routines, each with the page's own
words, and mails what is due), and an **MCP server**
(`POST /mcp`) that lets a chat client read all of it, those logs included — and
lets a person who is an Editor create and edit the catalog and the cadernos
through it, logged and revertible ("Alterações via MCP"), including a whole
code base's architecture documented into a caderno by the client model
(`get_code_documentation_guide`). Fork of the
generic infra from the
**akop-pro** reference project (forms, slots, JS modules, layout shells) — that
project's legacy domain (CRM, DISC, multi-tenancy) is not part of this one.
See `README.md` for an overview and feature list.

## Language

All code and everything the end user never sees — comments, docblocks,
commit messages, **pull request titles and descriptions**, this file,
internal error/log messages, seeder/migration comments — must be written in
English, regardless of the surrounding code's language. The one deliberate
exception is **user-facing text**: Toast/flash
messages, validation error strings, Blade view content, UI labels/
placeholders, and any string a Brazilian end user actually reads on screen —
those stay in Portuguese, since this app's real UI is PT-BR for Leo Madeiras
staff. When editing a file, don't "fix" surrounding user-facing Portuguese
strings while translating a comment near them, and don't translate a
comment's quoted reference to an actual on-screen label/button name (e.g. a
comment that says `the "Adicionar bloco" button` keeps that name verbatim —
it's what's really printed on the button).

The PR is named explicitly because it is the surface that drifted. Commit
subjects have held the line on their own; PR descriptions had been written in
both languages, which is the worse half to lose — a body is read by the same
people, about the same code, as the commits it collects, so a reviewer ends up
switching languages between two halves of one change. The same exception
applies there: a PT-BR string the user actually sees on screen is quoted
verbatim in the description, not translated.

## PPR — where knowledge lives

Every piece of guidance belongs to exactly one of three kinds. They differ in
how long they live and in what makes an agent read them:

| kind | holds | lives | read when | folder |
|---|---|---|---|---|
| **Rules** | how the code *is* | as long as the code | you touch a file it covers | `ppr/rules/` |
| **Processes** | how we *do* something that repeats | until we decide otherwise | you are about to do it | `ppr/processes/` |
| **Progress** | one piece of work with an end | until it ships, then `done/` | someone asks to work on it | `ppr/progress/` |

This file holds only what applies everywhere, always. One fact, one home:
never copy a rule into this file or into a generated one — edit the canonical
file under `ppr/` and run the sync (`ppr/processes/maintain-ppr/`).

**Code first.** Read the code a task touches before any rule: a rule holds what
that code cannot say about itself (the why, the traps, the decisions), never a
second description of it. Claude Code loads a rule by itself when a file it
covers is read or edited (`.claude/rules` links to `ppr/rules`), and Antigravity
from the copies in `.agents/rules/` — so in those, do not open rules ahead of
time. Codex does not: open a rule from the map below for a file you are about
to change. Read a process when you are about to do it, and a spec when someone
asks about that work. The map is generated from each file's own frontmatter.

<!-- ppr:map:start -->
### Rules — read before touching these files

- `ppr/rules/access-people-accounts.md` — Accounts of people: people.user_id, access links, grant, revoke and unlink. Files: `app/Models/User.php`, `app/Models/Person.php`, …
- `ppr/rules/blade-compiler-traps.md` — The ways the Blade compiler fails silently. Files: `resources/views/**`
- `ppr/rules/blade-components.md` — Blade views: the x-forms components, never a raw button/input/select/textarea/label, and the standing exceptions. Files: `resources/views/**/*.blade.php`
- `ppr/rules/cadernos-notebooks.md` — Cadernos: Notebook as the one container, the page tree, page: links, card grids. Files: `app/Models/Notebook.php`, `app/Models/DocumentationPage.php`, …
- `ppr/rules/css-and-docs-rendering.md` — Tailwind-first CSS, the two Markdown renderers, the reading screen, code blocks. Files: `resources/css/**`, `resources/views/**`, …
- `ppr/rules/data-ak-attribute-reference.md` — data-ak-* hooks: the prefix, THE module for each behaviour, and where a hook is documented (its own module). Files: `resources/js/modules/**`, `resources/views/**`
- `ppr/rules/deploy-and-scheduling.md` — Deploy and production: root stays out of the app's folder, scheduled commands run as www-data, the server's crontab. Files: `Envoy.blade.php`, `artisan`, …
- `ppr/rules/digibee-knowledge-base.md` — Digibee: the two corpora, the flowSpec context the MCP serves, redaction, digibeectl, reading logs. Files: `app/Support/Digibee/**`, `app/Actions/Digibee/**`, …
- `ppr/rules/doc-uml.md` — UML diagrams in a page ({% uml %}): placement, drawing, animation, the validator, fullscreen. Files: `app/Support/Documentation/UmlDiagram.php`, `resources/js/modules/docs-uml.js`, …
- `ppr/rules/docs-reader-surfaces.md` — The magic link and /docs: one reading screen for two audiences. Files: `app/Services/Documentation/DocumentationReader.php`, `app/Support/Documentation/ReaderUrls.php`, …
- `ppr/rules/docs-search-index.md` — The documentation search index, its ⌘K palette, the /docs global index, documentation:search-warm. Files: `app/Services/DocumentationSearchService.php`, `app/View/Components/Documentation/**`, …
- `ppr/rules/docs-secrets.md` — {% secret %} in documentation: the reveal action and its throttle. Files: `app/Support/Documentation/SecretText.php`, `app/Actions/Documentation/**`, …
- `ppr/rules/documentation-assistant.md` — The Assiste IA chat: its vaults and its prompt contract. Files: `app/Services/Documentation/DocumentationChat*.php`, `app/Services/Documentation/ContextPage*.php`, …
- `ppr/rules/ecosystem-map.md` — The /map canvas: solution level only, one arrow per pair, the hosting view. Files: `resources/js/modules/ecosystem-map.js`, `resources/js/modules/graph-canvas/*.js`, …
- `ppr/rules/eloquent-strict-and-search.md` — Eloquent strict mode's blind spot and whereFolded() for accent-insensitive search. Files: `app/Models/**`, `app/Services/**`, …
- `ppr/rules/entra-sso.md` — Entra SSO: silent sign-on, domain checks, middleware priority, the callback's try/catch exception. Files: `app/Support/Auth/EntraSso.php`, `app/Actions/Auth/ResolveEntraUser.php`, …
- `ppr/rules/errors-and-json-responses.md` — Exception render callbacks, the ValidationException shape, JSON cache headers. Files: `bootstrap/app.php`, `app/Exceptions/**`, …
- `ppr/rules/gitbook-import-and-doc-markdown.md` — gitbook:import and the documentation Markdown round trip. Files: `app/Console/Commands/ImportGitbookCommand.php`, `app/Console/Commands/ArchiveGitbookCommand.php`, …
- `ppr/rules/http-clients.md` — Outbound HTTP: explicit timeouts, one macro client per API, the two macro traps, never retrying a write that may have landed. Files: `app/Providers/AppServiceProvider.php`, `config/services.php`, …
- `ppr/rules/inline-edit-pattern.md` — x-ui.inline-edit: editing one card in place. Files: `resources/js/modules/inline-edit.js`, `resources/views/components/ui/inline-edit*.blade.php`, …
- `ppr/rules/js-modules-and-ajax.md` — JS module conventions, ajax.js's Promise contract, data-ak-ajax. Files: `resources/js/**`
- `ppr/rules/layout-shell-modal-toast.md` — The main layout's shells (#main-modal, #toast-container, #side-panel), the sidebar $sections array, Modal and Toast. Files: `resources/views/components/layouts/**`, `resources/js/**/*.js`, …
- `ppr/rules/mcp-server.md` — The MCP server: bearer tokens, what a token may read, the write tools, the write log and its revert. Files: `app/Mcp/**`, `app/Models/McpToken.php`, …
- `ppr/rules/media-and-uploads.md` — MediaLibrary collections and the upload rules. Files: `app/Http/Controllers/MediaController.php`, `app/Http/Controllers/NotebookContextDocumentController.php`, …
- `ppr/rules/proactive-watch.md` — The proactive watch: watch:scan, the Acompanhamento board, watch:notify, evidence lines. Files: `app/Support/Watch/**`, `app/Services/Watch/**`, …
- `ppr/rules/queued-jobs-and-polling.md` — Queued jobs: the UI polls with marker-poll.js, status endpoints stay cheap, one-turn-per-thread jobs need WithoutOverlapping. Files: `app/Jobs/**`, `resources/js/modules/marker-poll.js`, …
- `ppr/rules/roles-and-policies.md` — Roles (member/admin) plus a level per module; canView() and canEdit(). Files: `app/Policies/**`, `app/Enums/UserRole.php`, …
- `ppr/rules/side-panel.md` — The side panel shell and its docked mode. Files: `resources/js/modules/side-panel.js`, `resources/views/components/**`, …
- `ppr/rules/slugs-and-routing.md` — Slugs are lowercase ASCII; reserved segments; scoped bindings. Files: `routes/**`, `app/Rules/AsciiSlug.php`, …
- `ppr/rules/solution-relationships.md` — Who talks to whom: UML solution bindings, platform inference, manual interconnections. Files: `app/Support/Documentation/UmlSolutionBindings.php`, `app/Actions/Documentation/SyncPageSolutionLinks.php`, …
- `ppr/rules/solutions-spreadsheet.md` — The read-only catalog spreadsheet, its export and its magic link. Files: `app/Services/SolutionSpreadsheetService.php`, `app/Actions/ExportSolutionSpreadsheet.php`, …
- `ppr/rules/split-fiscal-dashboard.md` — The Monitoramento Digibee boards (Split Fiscal, SVL ⇄ ERP, VTEX): local copy, redaction, refresh cooldown. Files: `config/split_fiscal.php`, `config/svl_erp.php`, …
- `ppr/rules/testing-time.md` — Freezing time in window and TTL tests. Files: `tests/**`
- `ppr/rules/updatable-slots.md` — Updatable slots and preserving filters across a mutation. Files: `app/View/Components/**`, `resources/js/modules/ajax-slot.js`, …

### Processes — read before doing this

`ppr/processes/<name>/SKILL.md`, loaded as skills by every agent here: `digibee-logs`, `finish-spec`, `git-flow`, `maintain-ppr`.

### Progress — open work

- `ppr/progress/proactive-watch.md` — **on hold**
<!-- ppr:map:end -->

## Conventions

- Thin controllers:
  - broader logic lives in Services
  - Actions for single-purpose operations (single-purpose, constructor DI)
- Complex queries in Scopes or Query Builders
- Routes always with `->name()`
- Mobile-first with Tailwind
- Avoid:
  - fat controllers
  - `dd()` committed
  - raw queries
  - heavy logic in Blade
  - raw `<button>` tags (use `<x-forms.button>` — see `ppr/rules/blade-components.md`
    for the two things that legitimately emit the element)
- `env()` only inside `config/*.php` files — never call it directly in application code
- Sensitive env values must use Laravel's encrypted environment variables

## Controller Response Pattern

Controllers serve both HTML (normal GET) and JSON (AJAX) from the same action using `$request->wantsJson()`. Never create separate actions for AJAX variants:

```php
public function index(Request $request)
{
    if ($request->wantsJson()) {
        return response()->json([
            'updatableSlots' => [Users\Index::slot()],
        ]);
    }

    return view('users.index');
}

public function update(UserRequest $request, User $user)
{
    $user->update($request->validated());

    return response()->json([
        'message'        => 'Alterações salvas.',
        'updatableSlots' => [
            Users\Index::slot(),
            Users\HeaderWidget::slot(),
        ],
    ]);
}
```

## Architecture — Actions

Actions are single-purpose classes. Use constructor dependency injection:

```php
class AnalyzeProposal
{
    public function __construct(
        private readonly RagService $rag,
        private readonly ClaudeClient $claude,
    ) {}

    public function handle(Proposal $proposal): AnalysisResult
    {
        // single responsibility
    }
}
```

## Eloquent

- Always define return types on relationships:

```php
public function proposals(): HasMany
{
    return $this->hasMany(Proposal::class);
}
```

- Use local scopes for reusable query constraints:

```php
public function scopeActive(Builder $query): void
{
    $query->where('status', 'active');
}
```

- Avoid N+1: always eager load with `with()`, constrain to needed columns only:

```php
Proposal::with(['user:id,name', 'analysis:id,proposal_id,score'])->get();
```

- Use subquery selects and dynamic relationships for advanced queries instead of loading extra models
- Prefer `cursor()` for memory-efficient iteration over large datasets; use `lazyById()` for chunked processing; `lazy()` only for non-keyed sets

## DB Performance

- Eager load relationships — never lazy load in loops
- Constrain eager loads to only the columns actually needed
- Use `cursor()` / `lazyById()` for large result sets instead of `get()`
- Index foreign keys; use `constrained()` on migrations

## Migrations

- Always generate via `php artisan make:migration` — never create files manually
- Use `$table->foreignId('user_id')->constrained()` — never raw integer + separate index
- Never modify a migration that has already been deployed/run in production
- One migration = one concern

## Routing

- Implicit route model binding always preferred over manual `findOrFail()`
- Use scoped bindings for nested resources:

```php
Route::get('/proposals/{proposal}/analyses/{analysis}', ...)
    ->scopeBindings();
```

## Security

- Every model must define `$fillable` — no `$guarded = []` shortcuts
- Every controller action that mutates data must call `$this->authorize()` or use a Policy
- Validate all input via Form Request classes — no inline `$request->validate()` in controllers. **This one has no exception**, and the loophole to refuse is the plausible-sounding "it is one rule over a single file": a caderno's context-document upload is exactly that, and it has `StoreContextDocumentRequest` (which is also where the reasoning lives — a file or a long paste, one endpoint). A second endpoint doing the same thing inline is drift, not a judgement call:

```php
class StoreProposalRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string'],
        ];
    }
}
```

- Use array notation for validation rules (never pipe strings):

```php
// ✅
'email' => ['required', 'email', 'unique:users']

// ❌
'email' => 'required|email|unique:users'
```

## Caching

- Use `Cache::remember()` for standard TTL caching
- Use `Cache::flexible()` for stale-while-revalidate patterns (serve stale, refresh in background)
- Use `Cache::memo()` for per-request in-memory caching of repeated identical calls
- Never cache inside a loop — cache the full result set, then iterate

## Queue & Jobs

- `retry_after` in `config/queue.php` must always be greater than the job's `$timeout`
- Implement exponential backoff for retries:

```php
public function backoff(): array
{
    return [10, 30, 60];
}
```

- Use `ShouldDispatchAfterCommit` on jobs dispatched inside DB transactions to avoid race conditions
- Polling a queued job's outcome from the UI, and jobs that are one turn of a
  conversation: `ppr/rules/queued-jobs-and-polling.md`.

## Events & Notifications

- Use event discovery (auto-discovery via `EventServiceProvider`) instead of manually mapping listeners
- Run `php artisan event:cache` in production
- Implement `ShouldDispatchAfterCommit` on events dispatched inside transactions
- Queue notifications — never send synchronously in a request cycle

## Mail

- All Mailables must implement `ShouldQueue`
- Call `->afterCommit()` when dispatching mail inside a transaction
- Prefer Markdown mailables for maintainable templates

## HTTP Client

- Always set explicit timeouts, and call an external API through its own
  macro client registered in `AppServiceProvider::boot()` — the precedent and
  the traps are in `ppr/rules/http-clients.md`. LLM calls never go through
  `Http::`: they use the `laravel/ai` package (`DocumentationAgent::ask()`).

## Scheduling

- Always use `withoutOverlapping()` on commands that may run longer than the interval
- Use `onOneServer()` for multi-server deployments
- Use `runInBackground()` for non-blocking tasks
- Group related scheduled tasks with Schedule Groups
- In production a scheduled command runs as `www-data`, never root:
  `ppr/rules/deploy-and-scheduling.md`.

## Error Handling

- All exception renderers (`ValidationException`, `NotFoundHttpException`, etc.) are registered in `bootstrap/app.php` — both JSON (`wantsJson()`) and HTML responses are handled there
- **Never use try/catch in controllers** — exceptions bubble up and are handled centrally. The one exception is the Entra OAuth callback (`ppr/rules/entra-sso.md`).
- Define `report()` and `render()` directly on custom Exception classes for domain-specific handling
- Application exceptions should be self-contained
- Custom error PAGES live in `resources/views/errors/{status}.blade.php` (403, 404). They are deliberately self-contained (own `<html>`, no `x-layouts.layout`): the app shell renders a sidebar with `auth()->user()`, and a 404 also serves the one unauthenticated surface in the app — an expired public-documentation magic link
- Flash messages (`->with('error'|'status', …)` on a redirect) surface as a Toast, rendered by `x-layouts.toast` — the one Toast shell every layout includes (main, auth, both public ones), with `x-layouts.alert-modal` beside it in the main and auth layouts. Nothing read them at all before that existed, so `back()->with('error', …)` used to be written and silently dropped

## Collections

- Use higher-order messages where readable: `$proposals->each->analyze()`
- Prefer `cursor()` over `get()` for large Eloquent collections
- Use `->toQuery()` to convert a collection back to a query builder when needed

## Blade Views

- Use `$attributes->merge()` on all custom components to pass through HTML attributes
- Prefer `@pushOnce` over `@push` for scripts/styles that should only appear once
- Always prefer Blade components (`<x-...>`) over `@include` for reusable partials

## Testing

- Use `LazilyRefreshDatabase` instead of `RefreshDatabase` (faster)
- Use model assertions:

```php
$this->assertModelExists($proposal);
$this->assertModelMissing($deletedProposal);
```

- Use factory states for readable test setup:

```php
Proposal::factory()->analyzed()->forUser($user)->create();
```

- Use `Exceptions::fake()` to assert exceptions were thrown without crashing the test

## Style

- Use Laravel helpers over facades where shorter: `auth()`, `request()`, `now()`, `rescue()`
- Follow Laravel naming conventions: `StoreProposalRequest`, `ProposalPolicy`, `AnalysisSeeder`
- Prefer readable, expressive syntax over clever one-liners

---

## AJAX response shape

```json
{
    "message": "...",
    "title": "...",
    "type": "success|warning|error",
    "updatableSlots": [{ "id": "element-id", "content": "<html>" }],
    "redirect": "/url",
    "goToURL": "/url",
    "modalIdToClose": "modal-id",
    "reload": 1,
    "js": "..."
}
```

All fields optional. `Toast` and `Modal` are global singletons — no import needed.
