---
description: "The MCP server: bearer tokens, what a token may read, the write tools, the write log and its revert"
paths:
  - "app/Mcp/**"
  - "app/Models/McpToken.php"
  - "app/Policies/McpTokenPolicy.php"
  - "app/Http/Controllers/McpController.php"
  - "app/Http/Controllers/McpTokenController.php"
  - "app/Http/Controllers/Mcp/**"
  - "app/Http/Middleware/AuthenticateMcpRequest.php"
  - "app/Http/Requests/StoreMcpTokenRequest.php"
  - "app/Http/Requests/DestroyMcpTokenRequest.php"
  - "app/Http/Requests/RegisterOAuthClientRequest.php"
  - "config/mcp.php"
  - "config/passport.php"
  - "app/View/Components/Mcp/**"
  - "routes/mcp.php"
  - "resources/views/mcp/**"
  - "resources/views/components/mcp/**"
  - "database/factories/McpTokenFactory.php"
  - "app/Models/McpWrite.php"
  - "app/Policies/McpWritePolicy.php"
  - "app/Http/Controllers/McpWriteController.php"
  - "app/Http/Requests/*McpWrite*.php"
  - "app/Actions/Mcp/**"
  - "app/Actions/Catalog/**"
  - "app/Support/Catalog/**"
  - "app/Actions/Documentation/SavePageContent.php"
  - "ppr/progress/done/mcp-write-tools.md"
  - "app/Console/Commands/CalibrateShrinkGuardCommand.php"
---

### The MCP server — the catalog as a tool, and a token is not an account

`POST /mcp` lets Claude, ChatGPT and Gemini read this inventory: soluções
(with their relationships), pessoas, empresas and the published documentation,
as eleven read-only tools (`App\Mcp\ToolRegistry` — one of them,
`get_code_documentation_guide`, reads no record: it is the playbook and the
`{% uml %}` syntax, see `ppr/rules/doc-uml.md`) — and, since 2026-11-17, lets a
PERSON who is an Editor create and edit the catalog and the cadernos through
fifteen write tools (§ Writing, below) — plus five flowSpec CONTEXT tools
since 2026-12-03 (`App\Mcp\Tools\Digibee\*`, Documentation module: rules,
guidelines, examples, references, connector reference, validator — read-only, this app's
data; see `ppr/rules/digibee-knowledge-base.md`) and, since 2026-11-06, the
four Digibee logs tools (Integrations module), which
are the ONE exception to "this app's database and nothing beyond it": they
read the platform live with the session an admin sent, so they implement
`App\Mcp\ReachesOutside` and are described with `openWorldHint: true`. Their
rules (time-bounded search, who-asked record, rate limit, renewal message)
live in `ppr/rules/digibee-knowledge-base.md`. The two "Monitoramento Digibee" board
tools (`App\Mcp\Tools\Monitoring\*`, since 2026-12-10) are NOT among them: they
read the boards' local copy, so they reach nothing outside and declare no
module, like the boards themselves (`ppr/rules/split-fiscal-dashboard.md`). Never hard-code the tool
count in a test: count `ToolRegistry::TOOLS`. It is the app's one non-browser
surface — `routes/mcp.php`, the `mcp` middleware group, **no session, no CSRF,
no `web` middleware** — and it is deliberately small: `App\Mcp\McpServer` speaks the four
methods every client actually sends (`initialize`, `ping`, `tools/list`,
`tools/call`), answers plain JSON rather than an SSE stream, and holds no state
between requests.

**Two credentials, one `Actor`, and the second one is why anybody who is not a
programmer can connect.** A minted bearer token (`McpToken`) authenticates a
PROGRAM — a script, a CI job, an agent with no browser to consent in. An OAuth
2.1 access token authenticates a PERSON: they paste one URL into a connector
dialog, sign in with the Leo account they already have, and authorize. Both
arrive at `AuthenticateMcpRequest`, which turns either into an `App\Mcp\Actor`,
and nothing downstream ever asks which one it was holding.

The token half came first and was the right call for its audience; what it could
not do is be handed to a colleague. Copying a 49-character secret into a JSON
file over Teams is the workflow OAuth exists to delete, and the deletion is the
whole feature — not the protocol.

Four things the OAuth half decided, each reversible by accident:

- **The 401 now carries `resource_metadata`, and it is load-bearing.** It used
  to be a bare `WWW-Authenticate: Bearer`, deliberately, because advertising a
  flow the app did not implement left clients hanging on a document that 404s.
  That reasoning inverted the moment the flow existed: the parameter is exactly
  how a client discovers the authorization server, and without it a connector
  goes back to asking for a token.
- **`Actor::canRead()` mirrors the APP, not the credential.** Each tool
  declares `module(): ?AccessModule` (null = the published knowledge base,
  open to every account like `/docs`); a person's connection is shown only the
  tools of modules whose level is not None for them, and a minted token keeps
  the full read (an admin minted it and can delete it). A tool that forgets to
  declare does not compile. Filtering lives in `ToolRegistry::all()`, so a
  hidden tool is also UNKNOWN when called — the same sentence a typo gets —
  and `initialize` names the closed modules out loud, because a model that
  cannot see `search_solutions` concludes the catalog is empty.
- **Registration is open, and the redirect allowlist is its entire security.**
  RFC 7591 registration has to be callable by a client that holds nothing yet.
  What stops that from minting a client that redirects somebody's authorization
  code to a stranger is `config/mcp.php`'s `redirect_origins` (plus loopback,
  whose port a desktop client picks at runtime). A wildcard there re-opens
  exactly the hole the list closes.

**A broken OAuth half must not 500 the endpoint.** `AuthenticateMcpRequest`
catches whatever the guard throws and answers the ordinary 401. That is not
defensive habit: on the first production deploy the Passport keys had never been
generated, league/oauth2-server threw `Invalid key supplied` while merely LOOKING
at the request, and the anonymous probe every connector opens with came back 500
— which a client reads as "not an MCP server", stopping before it ever sees the
401 that says where to sign in. The keys live on the server and not in the repo
(`envoy run passport`, generated as www-data since Envoy connects as root), so
"the key is missing" is a state this endpoint has to stay legible in.

Passport carries the grant and nothing else: authorization code + PKCE (S256
only), public clients, no password/implicit/device grant, no client-management
API. Two scopes: `mcp` is a LABEL (what a connection READS is the account's
module levels, so asking for more gains nothing), and `mcp:write` is the one
real permission a token carries (§ Writing). `Passport::$withInheritedScopes`
is set to false explicitly: with it on, `mcp:write` would be a child of `mcp`
and every read-only connection would pass `tokenCan('mcp:write')`. `Passport::$deviceCodeGrantEnabled`
is turned off in `AppServiceProvider::register()` rather than `boot()`, because
Passport registers those routes in its own `boot()`, which runs first.

**`/mcp/connect` is the screen a person is sent to, and `/mcp-tokens` is not.**
The first answers to `auth` alone and lives beside the `/docs` routes (silent
Entra sign-on), open to every account by decision. The second still answers to `McpTokenPolicy` (admin), and
is reached from inside the first, and from its own rail entry — the sidebar
carries BOTH, because they are two audiences: "Conexão MCP" ungated, "Tokens
MCP" gated by `McpTokenPolicy`. Collapsing them into one ungated entry is what
broke `McpTokenAdminTest`: it was then the only consumer of the rail's generic
`canModel` gate. It is one of several now (the catalog entries, "Alterações via
MCP", "Sessão Digibee", "Componentes").

**`McpToken` is not a `User`, and must not become one.** An account is a person:
it has a role, a password, a session, and `people.user_id` may point at it. A
token authenticates a PROGRAM. Modelling it as a third `UserRole` would mean a
tier nobody can log in as and `auth()->user()` returning something that is not
human in the half of the app that assumes it is. OAuth did not change this — it
added the other kind of caller beside it.

Five rules the credential itself holds:

- **`sha256`, not bcrypt, and that is the right call here.** A password is
  hashed slowly because it is short and guessable; this is 40 characters of
  CSPRNG, so there is nothing to guess — and a slow hash cannot be an index,
  which would make every MCP request a full scan comparing row by row.
- **The plaintext exists for ONE response.** `McpToken::mint()` returns it,
  `Mcp\TokenList::slot($plain)` prints it once, and nothing stores it — not a
  flash message, not a session key, because both would put a live credential in
  the session store to save one screen. A lost token is replaced, never
  recovered.
- **Deleting IS revoking.** No `revoked_at`, no soft delete: the row is the
  credential, so removing it cuts access on the next request with nothing to
  restore.
- **`last_used_at` is throttled to once a minute.** A client sends `tools/list`
  and then a call per turn, so an unthrottled touch makes every read of the
  catalog a write to this table — and "posso apagar este token?" is answered
  exactly as well by a minute-old timestamp.
- **The rate limit keys on the CREDENTIAL, falling back to the IP.** Every request
  from a given chat product arrives from that product's egress range, so an
  IP-keyed bucket is shared by unrelated tokens and split for one token used
  from two devices. The IP fallback covers requests that never reached the
  middleware — a wrong token — which is the traffic worth limiting by origin,
  since without it guessing tokens is unthrottled.

**Documentation means the PUBLISHED cadernos and nothing else** — for every
caller except a writing connection (§ Writing)
(`App\Mcp\Support\ReadableNotebooks`, which is `Notebook::scopePublished()`
behind one door rather than four call sites). It is `/docs`'s rule, including
the part that looks like a mistake: an unpublished caderno is invisible even
though an admin minted the token and can read it in the app. `/docs` exists so
that "o que foi publicado" is answerable by looking at it, and this server
answers on behalf of a program in somebody else's chat window — the audience
furthest from that decision. Two things follow:

- **A slug that cannot be served answers with ONE message** for "não existe" and
  for "existe mas não foi publicado", like the dead magic link. Telling them
  apart lets whoever holds the token enumerate what this company runs by
  guessing names.
- **An empty corpus is a SENTENCE, not an empty list.** Until somebody publishes,
  `list_notebooks` legitimately returns nothing — and a model handed `[]` reports
  "não há documentação", which is false about an app holding 621 pages. The note
  says what is actually true and who can change it.

**`SecretText::mask()` is the load-bearing line of `GetDocumentationPage`.** That
tool is the SEVENTH surface handing a page's text to somebody and by far the most
exposed — the text leaves the building. A protected value exists so an
`Authorization` header can live in documentation without every editor reading it;
a bearer token in somebody's chat client is not the audience that rule was
relaxed for. What the model sees is `{% secret %}[[SECRET-k3j9x2ab]]{% endsecret %}`:
enough to say a value is there, nothing to quote. **There is deliberately no
reveal tool** — the plaintext has exactly one door (`RevealPageSecret`, throttled
per reader), and a second one reached by a static token would undo all of it.
The search index needs nothing, for the reason it always did: it indexes the
RENDERED html, so it indexes locks.

Five rules about what the tools return, each of which has a reason:

- **Every reference between things is a SLUG; no payload carries a numeric id.**
  An id the model quotes back is an id it cannot call anything with, and one it
  quotes to a person is a number that means nothing on any screen. A summary is
  a strict SUBSET of the full record for the same reason — `search_solutions`
  and `get_solution` have to be chainable without re-learning the shape.
- **Blank fields are DROPPED** (`Presenter::compact()`). Most optional columns
  are empty on most rows, and `"cloud": null` reads to a model as "this solution
  HAS no cloud" when it means "ninguém preencheu". `false` and `0` survive,
  being answers.
- **A truncated list says so.** `total`/`returned`/`truncated` on every search,
  because a model shown 25 results and no count reports "existem 25 soluções".
- **A filter the vocabulary does not know is REFUSED, never dropped**
  (`Mcp\Support\Vocabulary`). A silently ignored filter answers with the whole
  catalog and the model reports it as the filtered result — the one failure here
  that is confidently wrong rather than merely empty. The same class puts the
  catalog's values INTO the JSON Schema as an `enum` with their labels, since a
  model has never seen `iam` and would otherwise guess; `resolve()` then accepts
  the label back, because every payload prints labels and passing one back is the
  obvious thing to do.
- **The search reuses the app's own scopes**, `Solution::scopeFilter()` and
  friends, so the MCP cannot answer a different question from the screen
  somebody checks it against — and inherits `whereFolded()`, which matters more
  here than anywhere since a model types the accents it feels like typing.

Three smaller things paid for already:

- **Searching every caderno is bounded by TIME, not by a count.** A cold index
  costs ~6 s to build, so "todos os cadernos publicados" has a cost nobody can
  state in advance, and the failure it produces is the worst kind — a request
  that hangs until the gateway gives up. `SearchDocumentation` stops when its
  budget is spent and REPORTS which cadernos it did not reach, so a partial
  answer says it is partial. Never on the first caderno, though: a budget that
  can answer nothing turns a slow search into a silent empty one, which reads
  exactly like a corpus that does not mention the term.
- **A tool failure is a RESULT (`isError`), a protocol failure is a JSON-RPC
  error.** The line is who can fix it: a slug that matches nothing is the
  model's question and has to arrive where the model can read it, while a
  missing required argument is the client ignoring the schema and would fail
  identically on retry.
- **`GET /mcp` answers 405, not 404.** A 404 on the connector URL reads to
  whoever is configuring it as a wrong address; 405 says "right place, this
  server sends no stream".

**`/mcp-tokens` is what found a leak in the sidebar's `can` gate**, and the fix
is generic enough that it lives in AGENTS.md § Global layout rather than here.
The short version: the gate was written twice, once per nav loop, each
hard-coding `Notebook` as the model to ask about — so this admin-only entry was
correctly hidden in the desktop rail and offered to everybody in the mobile
drawer. It is computed once now, and an item names its own model with
`canModel`.


### Writing — a person, at Editor, who said yes to it

The fifteen write tools (`App\Mcp\Tools\Write\*`: create/update solution,
person, company, notebook and page, link/unlink a person to a solution,
`place_page`, and — since 2026-11-26 — set/remove an interconnection between
two solutions, `ppr/rules/solution-relationships.md`) are specified in `ppr/progress/done/mcp-write-tools.md`, which also
carries the three review rounds that shaped them. What to keep in mind before
touching any of it:

- **A tool writes only if it implements `App\Mcp\Writes`, and only a person
  reaches one.** `Actor::canWrite()` is all three of: an OAuth user (never a
  minted token — it carries no author and passes no policy), the access token
  carrying `mcp:write`, and `canEdit()` on the tool's module, asked live.
  `ToolRegistry::all()` hides a write tool otherwise, so it is unknown when
  called, like any hidden tool. The policy is still asked inside each tool.
- **`mcp:write` is a second consent.** Connections approved when the consent
  screen said "Ler" stay read-only until the person reconnects. It is
  advertised in both discovery documents and in the 401's `scope`, and
  `App\Mcp\McpScopeRepository` (bound over Passport's) strips it from an
  account that is an Editor of no writable module — at issue AND on every
  refresh. The consent screen (`mcp.authorize`, a closure in
  `AppServiceProvider::bootPassport()`) and `/mcp/connect` say what it allows.
  Whether every client actually REQUESTS it is the spec's phase 0, still open.
- **The safety net is the person, then the log.** `readOnlyHint: false` is what
  makes a client ask the person before each call; the guards' confirmation
  arguments repeat what would be lost so that question is legible. Every change
  goes to `mcp_writes` (encrypted, 180 days, the changed fields only, a
  relation as its whole set) and an admin reverts it — one row or a filtered
  selection — on "Alterações via MCP". A revert is skipped when the record
  changed since or the old value is no longer valid; reverting a create
  deletes the record only while it is untouched and bare.
- **`null` means "not sent".** `update_*` is a patch; emptying a field is
  `clear: [...]`, and a NOT NULL column with a default is refused there.
- **A create retried after a timeout returns the first record** (found in the
  person's own write log, not by name), naming any field the retry did not
  apply. A name somebody else already used is refused unless
  `allow_duplicate`. The name is locked BEFORE the transaction — on the
  `database` cache store, a lock row written inside it poisons a Postgres
  transaction.
- **A picture is the one write the log does NOT keep** (since 2026-11-17).
  `logo` (solution, company) and `photo` (person) on the create/update tools
  take a URL the server downloads — the shape a chat can use, since a model
  writes base64 token by token and cannot encode an image it only sees — or
  base64 / a data URI for a client reading a local file.
  `App\Mcp\Support\ImageArgument` validates it with the panel's own rule and
  stores it with `PublicImage::store()`; a URL is checked by `PublicUrl` on
  EVERY redirect hop, followed by hand. Emptying it is `clear: ["logo"]`. The
  person decided a picture needs no revert, so it never reaches `mcp_writes`
  (only a `MCP image write` line in the server log) and a revert of the same
  call's other fields leaves the picture alone.
- **The rules are the app's.** `App\Support\Catalog\*Rules` are what the six
  Store/Update Form Requests return, and `App\Actions\Catalog\Save*` what their
  controllers call — one implementation, two doors.
- **A page body is written whole, under a version, with loss guards.**
  `DocumentationPage::version()` (the text's md5, title excluded) goes out with
  `get_documentation_page` and must come back with `update_page`;
  `SavePageContent` re-checks it under a row lock, and the BROWSER EDITOR sends
  it too (`base_version`, a 409 `StalePageVersion` that stops its autosave), so
  neither side silently erases the other. A body that drops a protected value,
  a cited diagram, a `/files/` reference, or most of its length is refused
  until the call repeats the exact items (`remove_secrets`,
  `confirm_removals`, `shrink:N%`) — a UML diagram written into the page
  counts as `uml:{title}`. A NEW or changed `{% uml %}` that
  does not validate refuses the write with every problem
  (`GitbookRenderer::problems()`), on create and update alike — and so does a
  new `{% scene %}`, by name, since the scenes were retired (2026-12-03). The shrink thresholds live in ONE place,
  `App\Mcp\Support\ShrinkGuard`, because `mcp:calibrate-shrink-guard` replays
  that very rule over the Assiste IA's real rewrites (an APPLIED draft the
  guard would refuse is a false positive) — change the numbers only with its
  output in hand. Its first production run (2026-12-15) kept 60% / 2,000:
  1 of 100 applied rewrites refused, the same at any ratio from 40% to 60%.
- **A writing connection reads the unpublished cadernos too**
  (`App\Mcp\Support\ReadableNotebooks`, which replaced `PublishedNotebooks`),
  each marked `"published": false`. Everybody else keeps the published-only
  rule above, and the not-found sentence stays one sentence for all.
- **Known limits, to watch rather than build.** Only Claude.ai has been seen
  requesting both scopes (`mcp` and `mcp:write`) on its own; ChatGPT and
  Gemini are untested. If one of them asks for `mcp` alone, its people cannot
  write, and the fallback is the per-person switch "Permitir edição pelo MCP"
  on `/mcp/connect` (`ppr/progress/done/mcp-write-tools.md` §3). And a page body is
  written whole: if the loss guards often refuse legitimate edits, the answer
  is partial edits (`old_text`/`new_text`, left out of v1), not looser
  guards. Whether the shrink guard is too LOOSE rests on 10 discarded
  Assiste IA drafts only: run the calibration again once there are more.
