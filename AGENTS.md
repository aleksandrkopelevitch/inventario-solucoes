# Inventário de Soluções — Claude Guidelines

Catalog of Leo Madeiras' solutions/integrations: solution, people and company
records, a documentation module (**cadernos** — a page tree per `Notebook`,
each linked to 0..N solutions, whose pages may carry animated **scenes**: a
flow of steps, a before/after, a tree, a side-by-side comparison, a timeline —
and static **UML diagrams** written into the text: sequence, class, component,
deployment, use case, activity, state, package — whose `"solution"`
bindings are where the catalog learns who talks to whom),
an internal **knowledge base** (`/docs` — the cadernos an admin published, read
by anybody with a Leo account, most of whom arrive through Entra SSO, opening on
a home caderno's page beside a filterable rail of every caderno, with a ⌘K
palette that searches one caderno or all of them at once),
the **relationships** between solutions (on each solution's page and on a
read-only map of the ecosystem, derived from those UML diagrams plus the
interconnections people record by hand), the **Comitê de
Arquitetura** module (`/submissions` — a proposal prepared, interviewed,
rendered as a deck and deliberated), an **Especialista em Integrações**
(`/flowspec` — generates a Digibee flowSpec, and writes it into a pipeline,
deploys, tests and corrects it in rounds), **Logs Digibee** (`/digibee-logs` —
production execution logs read live with a session an admin sends from their
own browser, "Sessão Digibee"; Integrations module), a **Split Fiscal**
dashboard (`/split-fiscal` — the SAP ⇄ Digibee ⇄ PromobERP pipelines drawn for
non-technical readers, from a local copy synced every five minutes; any Leo
account, and a magic link for people outside Leo), and an **MCP server**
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

## Detailed rules live in `.claude/rules/`

This file holds what applies everywhere. Everything module-specific was moved
into `.claude/rules/*.md`, each carrying a `paths:` front-matter block so it is
read only when a file it covers is being read or written. Nothing was deleted —
if a rule you expect is not here, it is in one of these:

| file | covers |
|---|---|
| `cadernos-notebooks.md` | `Notebook` as the one container, the page tree, `page:` links, card grids |
| `docs-reader-surfaces.md` | the magic link and `/docs`, one screen in two audiences |
| `docs-search-index.md` | the documentation search index and its ⌘K palette, the `/docs` global index, `documentation:search-warm` |
| `docs-secrets.md` | `{% secret %}`, the reveal action, the throttle |
| `documentation-assistant.md` | the Assiste IA chat, its vaults and its prompt contract |
| `doc-uml.md` | UML diagrams in a page (`{% uml %}`): the author places, `docs-uml.js` draws; one validator for the reader and the MCP; fullscreen; the code-documentation guide |
| `doc-scenes.md` | animated scenes in a page ("Fluxo em etapas", "Antes → depois", "Árvore", "Comparação lado a lado", "Linha do tempo"): the model picks words, `docs-scene.js` draws; the icon catalogue; the pause button |
| `cati-submissions.md` | the committee module: stages, the checklist, the interview, the deck |
| `digibee-knowledge-base.md` | the two Digibee corpora, redaction, `digibeectl` boundaries, reading logs (`digibee:logs`, the local MCP, the server's "Sessão Digibee" bookmarklet) |
| `flowspec-pipeline-write.md` | writing a flowSpec into a pipeline, deploy and the test matrix |
| `mcp-server.md` | the MCP server, its bearer token, what a token may read, and the write tools (`mcp:write`, the write log, the revert) |
| `eloquent-strict-and-search.md` | strict mode's blind spot, `whereFolded()` |
| `slugs-and-routing.md` | a slug is lowercase ASCII, reserved segments, scoped bindings |
| `access-people-accounts.md` | `people.user_id`, access links, grant/revoke/unlink |
| `entra-sso.md` | silent sign-on, domain checks, middleware priority |
| `roles-and-policies.md` | the four roles and the four predicates |
| `errors-and-json-responses.md` | render callbacks, the `ValidationException` shape, JSON cache headers |
| `blade-compiler-traps.md` | the ways the Blade compiler fails silently |
| `css-and-docs-rendering.md` | Tailwind-first CSS, the two Markdown renderers, the reading screen, code blocks |
| `js-modules-and-ajax.md` | the module conventions, `ajax.js`'s Promise contract, `data-ak-ajax` |
| `updatable-slots.md` | updatable slots and preserving filters across a mutation |
| `side-panel.md` | the side panel shell, docked mode |
| `media-and-uploads.md` | the MediaLibrary collections and the upload rules |
| `testing-time.md` | freezing time in window/TTL tests |
| `data-ak-attribute-reference.md` | the `data-ak-*` hook table |
| `flowspec-context-attachments.md` | flowSpec chat attachments and the token meter |
| `gitbook-import-and-doc-markdown.md` | `gitbook:import` and the Markdown round trip |
| `inline-edit-pattern.md` | `x-ui.inline-edit` |
| `solutions-spreadsheet.md` | the read-only catalog spreadsheet, its export and its magic link |
| `ecosystem-map.md` | the `/map` canvas: solution level only, one arrow per pair, the hosting view |
| `solution-relationships.md` | who talks to whom: `"solution"` bindings in `{% uml %}`, `uml_solution_links`, platform ("via") inference, manual interconnections and their override, the "Relacionamentos" card, the MCP's `set/remove_solution_relationship` |
| `split-fiscal-dashboard.md` | the Split Fiscal dashboard (`/split-fiscal` + magic link): a local copy synced every 5 min, redacted at rest, the global 10 s refresh cooldown, the process map in `config/split_fiscal.php` |

When a rule changes, edit it where it lives. When adding one, give it a
`paths:` list of globs that actually resolve — a glob pointing at a renamed file
never loads, and fails silently.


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
  - raw `<button>` tags (use `<x-forms.button>` — see § Blade components for
    the two things that legitimately emit the element)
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
- Validate all input via Form Request classes — no inline `$request->validate()` in controllers. **This one has no exception**, and the loophole to refuse is the plausible-sounding "it is one rule over a single file": the committee's diagram upload is exactly that, and it has `StoreSubmissionDiagramUploadRequest` (which is also where the reasoning lives — SVG accepted, deliberately not the app's shared image rule). A second endpoint doing the same thing inline is drift, not a judgement call:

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
- **UI reflects a queued job's outcome via polling, not broadcasting**
  (`resources/js/modules/websocket.js` was removed as dead code with zero
  consumers). **There is one polling module, `marker-poll.js`, and a new
  screen uses it rather than writing a loop**: render
  `data-ak-poll="{{ $statusUrl }}"` (optionally `-interval`, `-max`,
  `-give-up="texto"`) on a marker INSIDE the slot the endpoint swaps, and the
  module polls while the marker is on the page — one `setTimeout` chain per
  URL, so two jobs on one screen never wait on each other and a slow answer
  never lands after a newer one. It swaps whenever the response carries
  `updatableSlots`, stops when a swap removes the marker, pauses while the tab
  is hidden (no request, no attempt spent; it asks at once on return), and past the ceiling
  shows a **user-visible Toast** (don't poll forever in silence if the queue
  worker is down) and dispatches `ak:poll-gave-up` for a screen with something
  to undo. It replaced four hand-written copies (the three chats and the
  pipeline lifecycle), one of which kept the committee's chat reply waiting
  behind its pre-review. Reference job: `App\Jobs\GenerateFlowspecReply`. The status endpoint must stay cheap while the job is
  still pending: build/render the actual updatable slot only once the result
  is ready — computing it on every poll tick (every 2–3s, for a job that can
  take minutes) wastes a full query+render cycle on data the client discards.
- **A job representing one turn of a sequential conversation/thread** (one
  reply per prior message, order matters) needs `WithoutOverlapping` keyed by
  the thread/chat id — without it, two rapid submissions to the same thread
  run concurrently and violate the "one pending turn at a time" assumption
  the UI/polling logic makes. Bump `$tries` well above 1 when adding it: each
  blocked overlap is released back to the queue and retried (a wait, not a
  real failure), and a release counts against `$tries`.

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

- Always set explicit timeouts — never leave them at default:

```php
Http::timeout(30)->connectTimeout(5)->get($url);
```

- Create service-specific macro clients for external APIs. All of them are
  registered in `AppServiceProvider::boot()` — `Http::gitbook()`,
  `Http::gitbookAsset()`, `Http::digibeeDocs()` and `Http::digibeeDesign()`
  (that last one delegates to `DigibeeAuthResolver`, since its credential and
  its `Authorization` scheme are resolved per call). `gitbook` is the plainest
  precedent to copy:

```php
// AppServiceProvider
Http::macro('gitbook', fn () => Http::baseUrl((string) config('services.gitbook.url'))
    ->withToken((string) config('services.gitbook.token'))
    ->timeout((int) config('services.gitbook.timeout'))
    ->connectTimeout(5)
    ->acceptJson());

// Usage
Http::gitbook()->get('/spaces/' . $id . '/content/pages');
```

  Note the LLM calls are not here: every AI feature (flowSpec F8, the
  documentation and CATI chats) goes through the `laravel/ai` package, keyed
  off `config/services.php` (`services.documentation_ai.*` and friends), never
  through `Http::`.

Two traps live in that macro, both found the hard way on the first real import:

- **`retry(..., throw: false)` is load-bearing, not a preference.** `retry()`
  otherwise throws a raw `RequestException` the instant a response fails, which
  jumps straight over the client's own `$response->failed()` check — and with it
  every operator-facing message the domain exception authors. Adding a retry to
  an existing client silently changes its error contract; a test asserting the
  authored message is what catches it.
- **A `Http::macro()` closure is REBOUND to the PendingRequest.**
  `Macroable::__call` does `$macro->bindTo($this, static::class)`, so `self::` /
  `static::` inside the closure resolve to `Illuminate\Http\Client\PendingRequest`
  — `self::isTransient($e)` dies with `Method PendingRequest::isTransient does
  not exist`, pointing at a line that looks perfectly correct. Put shared logic
  in its own class and call it by an imported name (`TransientHttpFailure::
  matches()`); `use` statements are resolved at compile time and are immune.

And one trap in what gets retried at all: **a write that must not happen twice
is not retried on a timeout or a 5xx.** The far side may already have done it —
a Digibee pipeline create whose answer was lost made the pipeline, and a second
POST made an undeletable twin. `Http::digibeeDesign(repeatable: false)` (create,
deploy) retries only what `App\Support\Digibee\UnsentRequest` proves never
landed: no DNS, no connection, a CONNECT timeout, a 429/503. A queued job doing
such writes gets the same treatment: `RunPipelineLifecycle` has
`maxExceptions = 1`, `failOnTimeout`, and closes a run it finds already
`Running` instead of starting it over.

## Scheduling

- Always use `withoutOverlapping()` on commands that may run longer than the interval
- Use `onOneServer()` for multi-server deployments
- Use `runInBackground()` for non-blocking tasks
- Group related scheduled tasks with Schedule Groups
- **In production a scheduled command runs as `www-data`**, from www-data's
  crontab (`schedule:run` every minute), like php-fpm and the queue workers.
  It ran from root's until 2026-11-02. The Digibee docs sync then left its
  mirror as `0700 root:root`, a directory the app could not even enter, and the
  local disk's `throw => false` turns a blocked write into silence. Two
  consequences for a new scheduled command:
  - Whatever it writes outside `storage/` must be added to the `chown` in
    `Envoy.blade.php`, since the deploy runs as root. Today the only such file is
    `database/data/digibee_connector_cards.json`, a git-tracked file the app
    rewrites, which `git reset --hard` recreates as root.
  - Anything that must be ready before a reader asks (an index, a cache) belongs
    BOTH in the schedule and after `up` in the deploy, like
    `documentation:search-warm`. A cache TTL counts from the write, not from the
    last read, so "it is read every day" does not keep it alive.

## Error Handling

- All exception renderers (`ValidationException`, `NotFoundHttpException`, etc.) are registered in `bootstrap/app.php` — both JSON (`wantsJson()`) and HTML responses are handled there
- **Never use try/catch in controllers** — exceptions bubble up and are handled centrally.

  **One exception, and it is the only one:** the Entra OAuth callback
  (`Auth\EntraController::callback`). It is the one action in the app with no
  authenticated shell to render an error into — the central renderer would
  answer an unsigned-in person with the app's own error page — so every way
  the round trip can fail has to become a redirect to `login.create` carrying
  a flash, and the three catches are three DIFFERENT outcomes: a refusal this
  app decided (`EntraSignInRejected`, shown even on a silent attempt, because
  the person is going to press the button next and would otherwise get the
  same silence twice), a lost session state (`InvalidStateException` — a stale
  tab or somebody else's callback, where starting over is the honest answer)
  and anything else, which is `report()`ed and generalised. A new catch there
  keeps that shape; a catch anywhere else in a controller does not get one.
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

## Blade components

Use custom form components instead of raw HTML — **never write a raw `<button>`, `<input>`, `<select>`, `<textarea>`, or `<label>`**. The rule is about the app's CONTROLS, not about the elements: what it forbids is hand-rolling a second `<x-forms.button>` (relief, spinner/label spans, padding, focus ring) next to the real one. Two places legitimately emit the raw element:

- **The form components themselves** (`components/forms/*.blade.php`) — they are the primitives the rule points at; `chips` and `image-upload` build their own controls for the same reason.
- **A control that is accessibly a button but is not one of the app's buttons**: a link-styled action (`text-accent hover:underline`, driven by `data-ak-ajax` over a hidden bodyless form), a disclosure or dropdown trigger, a sortable `<th>`, a row that jumps to a section, the fake search field that opens the palette, a `data-close` ×. Giving one of those `<x-forms.button>` chrome would be the mistake, not the fix.

The line is whether the thing READS as a button — and when it does, use the component even for an icon: `components/notebooks/index.blade.php` uses `<x-forms.button variant="ghost">` for the pencil precisely so the trash beside it would not become a second exception. Standing exceptions, all of the second kind — under `resources/views/components/`: `docs/notebook-switcher`, `documentation/pages-nav`, `documentation/search-panel`, `layouts/public-docs`, `notebooks/share-panel`, `people/access`, `people/accounts`, `solutions/notebooks`, `submissions/progress`, `ui/public-link`, `ui/sortable-th`; plus `resources/views/profile/edit.blade.php`.

The components:
`<x-forms.input>`, `<x-forms.select>`, `<x-forms.textarea>`, `<x-forms.button>`, `<x-forms.label>`, `<x-forms.file>`, `<x-forms.checkbox>`, `<x-forms.radio-group>`, `<x-forms.radio>`, `<x-forms.field>` (label+hint+error wrapper), `<x-forms.toggle>` (boolean switch), `<x-forms.image-upload>`, `<x-forms.chips>` (multi-select with role)

The `<x-forms.button>` component emits the `data-spinner` / `data-label` spans
itself — never write them at a call site — and accepts an optional `type`
attribute (default: `submit`):

```html
<x-forms.button>Salvar</x-forms.button>
<x-forms.button type="button">Cancelar</x-forms.button>
```

Never pass `type="button"` on a button that also carries `data-ak-ajax` — Enter
stops working, silently (see `.claude/rules/js-modules-and-ajax.md`).

Icons: `<x-heroicon-o-home class="w-5 h-5" />` (outline) or `<x-heroicon-s-home />` (solid).

## Global layout (`layout.blade.php`)

The main layout (green sidebar + light canvas, Leo identity) permanently
includes the following shells — **don't recreate them in individual pages**:

- `#alert-modal` — `Modal.loadAlert({...})`
- `#main-modal` — `Modal.loadFromURLAndOpen('main-modal', url)`
- `#toast-container` — `Toast.show(msg)` / `Toast.open({...})`
- `#side-panel` — generic side panel, content via AJAX

Every new GET-accessible page needs an entry in the sidebar nav (the
`$sections` array at the top of the layout) — without it the page is
orphaned, reachable only by typing the URL directly. The `active` key
accepts a string or an array of `routeIs()` patterns; use an array when an
item needs to light up on several routes (e.g. "Soluções" lists
`['solutions.index', 'solutions.show']`, so it stays lit on a solution's detail
page too). A page that gets its own top-level section should LEAVE any borrowed
patterns behind: an item still listing the new section's routes would light two
rail items at once.

An item an account may not open declares the ability it needs (`can`) and the
model that ability belongs to (`canModel`, defaulting to `Notebook`) — the rail
hides what would answer 403 rather than offering it. **The check runs ONCE, in
the `$sections` block**, because the desktop rail and the mobile drawer are two
loops over the same array: it used to live in both, each hard-coding `Notebook`,
so an entry gated by a policy of its own was correctly hidden in one and offered
to everybody in the other. `NotebookPolicy::viewAny` says yes to every `Viewer`,
which is why that stayed invisible while the knowledge-base settings were the
only gated entry.

> The dynamic `#dashboard-bg` (gradient/photo by user preference) from the
> akop-pro reference project was **removed** when applying the Leo identity
> — don't reintroduce it. `ProfileController::customizePanel/updatePreferences`
> and `App\Support\BackgroundPhoto`/`App\Enums\BackgroundTheme` are now
> orphaned (no route/active UI pointing to them); don't build on top of this
> without first confirming whether it still makes sense.

## Modal

```js
// Simple alert (uses #alert-modal)
Modal.loadAlert({ title: 'Atenção', content: 'Mensagem', type: 'warning' })

// AJAX content (uses #main-modal)
Modal.loadFromURLAndOpen('main-modal', '/url')
// Endpoint returns: { "content": "<html>" }
```

Buttons with `data-close` inside any `<dialog>` close automatically.

## Toast

```js
Toast.show('Salvo.')                   // success by default
Toast.show('Atenção.', 'warning')
Toast.open({ title: 'T', content: 'C', type: 'error' })
```

Toast and `Modal.loadAlert` render `title`/`content` as TEXT (`textContent`),
never markup — messages carry names people typed, and as `innerHTML` that was a
stored XSS. Don't put HTML in a message; it will show as literal tags.
