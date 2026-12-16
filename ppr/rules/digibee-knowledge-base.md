---
description: "Digibee: the two corpora, the flowSpec context the MCP serves, redaction, digibeectl, reading logs"
paths:
  - "app/Support/Digibee/**"
  - "app/Actions/Digibee/**"
  - "app/Console/Commands/*Digibee*.php"
  - "app/Console/Commands/*Pipeline*.php"
  - "database/data/digibee_*.json"
  - "app/Http/Controllers/DigibeeSessionController.php"
  - "app/Models/DigibeeMonitorSession.php"
  - "app/Models/DigibeeLog*.php"
  - "app/Mcp/Tools/Digibee/**"
  - "resources/views/digibee-session/**"
  - "resources/views/components/digibee/**"
  - "resources/js/modules/digibee-session-import.js"
  - "scripts/digibee-*.mjs"
  - "scripts/lib/digibee-*.mjs"
  - "routes/digibee-stream.php"
  - "app/Http/Controllers/DigibeeStreamCaptureController.php"
  - "app/Http/Requests/CaptureDigibeeStreamRequest.php"
  - "tests/Feature/DigibeeStreamCaptureTest.php"
  - "app/Services/Flowspec/**"
  - "resources/data/mcp/digibee-flowspec-guide.md"
  - "tests/Feature/DigibeeFlowspecContextTest.php"
---

### Writing a flowSpec is the client's job; iSol serves the context (since 2026-12-03)

The Especialista em Integrações (`/flowspec`: a chat that generated a flowSpec,
then wrote it into a pipeline, deployed, tested and corrected it in rounds) was
removed on 2026-12-03, by the user's decision, together with the "Logs Digibee"
screen. A flowSpec is now written by the person's OWN agent (Claude and the
like), and iSol is context only, through five MCP tools
(`App\Mcp\Tools\Digibee\`) in the **Documentation** module — every account that
reads the documentation may write a flowSpec with its agent (the user's call,
2026-12-03). Not Integrations: that module also holds the production log
tools, and opening it to everybody would open those too.

- `get_digibee_flowspec_guide` — the platform rules
  (`resources/data/mcp/digibee-flowspec-guide.md`, the ten rules the old system
  prompt carried, versioned WITH the validator because they describe what it
  checks), the house guidelines, the component catalog, the example index and
  the connectors that have a reference.
- `get_digibee_flowspec_example` — one real pipeline, whole.
- `get_digibee_connector_reference` — the card + tenant-usage pair (below).
- `get_digibee_flowspec_reference` — one page of the "Referências" section
  (component templates, architecture patterns, BigQuery, known errors), served
  on demand because it is too long to ride on every guide answer.
- `validate_digibee_flowspec` — `DigibeeFlowspecNormalizer` then
  `DigibeeFlowspecValidator`, exactly what the correction loop ran, with the
  normalized document handed back, since it carries the fixes — plus
  `DigibeeFlowspecAdvisor`'s WARNINGS (below).

**The guidelines and the examples live in a CADERNO PAGE**: the "flow-spec"
page of the platform docs caderno (`digibee-documentacao-da-plataforma`), found
by both slugs (`services.digibee.flowspec_context.notebook` / `.page`; an empty
page means root sections). They began the same day as a caderno of their own,
which a rename hid from the first, by-name lookup, and which the user then
folded into the docs caderno. `App\Support\Digibee\FlowspecContextNotebook`
reads the children of that page's sections "Diretivas" and "Exemplos", found by
TITLE (renaming one still hides it). Sharing the docs caderno is safe because
`ImportDigibeeDocsNotebook` matches by title within parent and never deletes a
page it did not make. The import finds that caderno by SLUG too
(`services.digibee.docs_notebook_slug`; the name is only a fallback and what a
first import creates it with): it was renamed "Digibee • Documentação e Contexto
FlowSpec", and the by-name lookup it had would have built a second 581-page copy
on the next weekly run. `MoveFlowspecContextToNotebook` moved the two old tables there once, by
migration, before they were dropped; inactive rows went to "Inativos", which no
tool serves. A caderno because the content is prose people edit, and an
Editor's agent can edit it through `update_page`; the tools read it directly,
not through `ReadableNotebooks`, so it serves without being published.

**The team's Claude Desktop skill `digibee-flowspec` was folded in on
2026-12-04** (the user's decision): its rules became pages of "Diretivas", its
`references/` folder the "Referências" section, and the checks of its
`validate_flowspec.py` that the validator did not already make became
`App\Services\Flowspec\DigibeeFlowspecAdvisor`. The skill is reduced to a
pointer at these tools, so there is one source. Two things decided there:

- **The advisor WARNS, it never fails validation.** Its rules were learned from
  defects in test runs (REST throwing on a status, a choice testing a status the
  REST error output does not carry, a `customError` that does not parse, the
  trigger envelope logged at the entry...), not measured against the tenant's
  201 pipelines the way the validator's errors were — and twice a rule written
  that way rejected pipelines that were already right. The skill's "maxRetry
  must be a number" was left out because the tenant's own pipelines contradict
  it, and `customError: "{{ message.$ }}"` (the commonest real one) is not
  reported as unparseable.
- **The advisor must never throw, and a warning must be one the agent can
  trust.** It runs on every validation, including documents the validator is
  about to reject, so it reads every document value through its `text()` (an
  object is JSON-encoded and still searched) rather than casting: a `headers`
  written as an object once turned the whole `validate_digibee_flowspec` answer
  into an internal error. And a false warning gets "fixed": the agent changes
  a correct pipeline to silence it. Three were found in review on 2026-12-04
  — `is-boolean()` taken for `boolean()`, and every 2xx test after a REST
  except the house's exact spelling (`== 200`, `< 300`) reported as testing a
  status outside 2xx — so a check matches the defect, not a lookalike, and gets
  a dataset of the near misses in `DigibeeFlowspecContextTest`.
- **Field evidence beat the docs on the Script alias.** Digibee lists Script
  among the connectors with an Alias, and the skill saw
  `{{ step.<script-alias>.campo }}` resolve to null in a real run; the
  guidelines and rule 7 of the guide now say to read `{{ message.output }}`
  right after a Script and to carry data forward by Session Management
  (PUT, then GET, which merges) rather than by alias in body/header/URL.

**Every change that alters what an agent does gets a dated entry in the
"Novidades" page** (slug `novidades`, first page of "Referências"): a new or
rewritten guideline, a corrected example, a validator or advisor rule, a change
to the guide's rules in `resources/data/mcp/digibee-flowspec-guide.md`. Nothing
else records what changed — the content is caderno data, not git history — and
the first time somebody asked a client "what is new in /digibee-flowspec", it
could only guess from the current text. Being a reference page, it is listed by
the guide and served by `get_digibee_flowspec_reference` with no code of its own.

What is still true of the corpus below: the component catalog is 34 names and
15 step types, and `DigibeeFlowspecValidator` checks `params` in exactly two
places — a track branch's `onProcess`/`onException`, and the Object Store
upsert triple. **Every other connector's params are unchecked**, so an invented
shape validates clean and fails when a person pastes it into the canvas. That is
what the connector reference is for.

### The Digibee knowledge base — two corpora, and neither one substitutes for the other

Two sources close that, and they answer different questions:

- **The platform docs** (`docs.digibee.com`) say what a parameter MEANS — type,
  default, allowed values, the condition that makes it appear.
- **Our own pipelines** (`digibeectl`) say what it is CALLED. Measured over the
  real export: REST V2's documented **Verb** is written `operation` in all 129
  real steps, and **Send A File** is `sendBinaryFile`. No published page prints
  a JSON key, because the docs describe the SCREEN.

So a connector card and its tenant-usage block are served as a PAIR, by
`get_digibee_connector_reference`, for the connectors the agent names. Neither
half alone is enough, and merging them into one artifact would lose which half is a vendor
statement and which is an observation about us.

**Files and a name lookup, deliberately not RAG.** The retrieval question here
is a SYMBOL — "what does `object-store-connector` take" — and the symbol is
known exactly on both sides. An approximate index would be strictly worse at the
only question being asked, and it would blur exactly the pairs that matter
(`jslt`/`jolt`, `soap-v2`/`soap-v3`). It would also cost the property the
validator and the flowSpec guide are built on: `digibee_component_catalog.json`
is a static file "de propósito: é o que faz a geração ser reprodutível e
testável" (written when iSol still generated pipelines itself), and "was the
right document retrieved?" is not a testable question about a vector index.
`pgvector` is also not installed on the dev Postgres, and production is a
droplet shared with two other apps. What genuinely IS fuzzy ("how do I do X in
Digibee") already has a hosted answer: GitBook serves
`GET <page>.md?ask=<question>&goal=<goal>` over this same corpus, always
current — there is nothing there worth re-implementing with embeddings.

#### What is committed, and what is not

| | lives in | in git |
|---|---|---|
| the docs mirror | `storage/app/private/digibee-docs/` | no — re-syncable |
| the pipeline export | `storage/app/private/digibee-pipelines/` | no — internal hostnames and IPs |
| `digibee_connector_docs.json` (connector → page) | `database/data/` | **yes** — curated |
| `digibee_connector_cards.json` (distilled params) | `database/data/` | **yes** — derived |
| `digibee_tenant_vocabulary.json` (real keys, globals, accounts) | `database/data/` | **yes** — derived and scrubbed |

The derived artifacts are committed for the same reason the catalog is: a
generated flowSpec has to be reproducible from a checkout, and a change to what
the model is taught has to show up in a diff somebody reads. **Their paths are
config-driven** (`services.digibee.cards_path` / `vocabulary_path`) purely so a
test that rebuilds them from a two-page fixture does not leave the repo holding
one card instead of thirty-four — which is exactly what happened the first time.

**In production the scheduled sync rewrites the cards file in place, as
www-data** (the scheduler sits in www-data's crontab since 2026-11-02). It is the
one git-tracked file the app writes at runtime, and it needs nothing of its own
from the deploy: `Envoy.blade.php` runs git as www-data after handing the whole
tree to it, so `git reset --hard` recreates the file with the owner that
rewrites it. While the scheduler still ran as root, the sync
left `storage/app/private/digibee-docs/` as `0700 root:root`, which www-data
cannot even enter. Since the disk is `throw => false`, a sync blocked that way
writes nothing and reports nothing, and the import then stops at "No corpus yet".

#### `digibeectl` never runs on the server

The credential is the interactive one a developer logs in with, and its scope
reaches creating and DELETING deployments in production. Digibee publishes no
read-only alternative: the "Digibee APIs" product is in beta and its key covers
the Pipeline Metrics API only (checked against their platform-administration
docs, 2026-09-02). So `digibee:pipelines:pull` is deliberately absent from
`routes/console.php` while `digibee:docs:sync` and `digibee:docs:import` are
scheduled there — the docs half is public HTTP with no credential at all. The
periodic pipeline pull belongs on a workstation or ops box that publishes the
derived JSON: **the artifact travels, the credential does not.**

**That rule is about the LOGIN credential; a digibeectl TOKEN is a different
risk object.** A token (Administration → Digibeectl) carries an explicit
permission list in its own JWT, environment scoping included, so one can be cut
to create and deploy in TEST only, with no delete and no production. From
2026-09-11 to 2026-12-03 such a token let the Especialista em Integrações design
and deploy pipelines from the server; it left with that module, and today
the server holds no digibeectl token: what it reads logs with is a person's web
session ("Sessão Digibee", below). Should one come back: the BINARY still
never runs on the server — plain HTTP only — `digibee:pipelines:pull` still
needs the broad interactive credential and stays off it, and a scoped token in
`.env` must be an ENCRYPTED environment variable: it is valid for ten years, so
nothing expires to bound a leak.

#### Reading production logs: `digibee:logs`, a person's session, workstation only

Nothing official reads execution logs: digibeectl has no logs verb (only
`get metrics`, counts), Digibee's "MCP" is the MCP Server *Trigger* (expose your
own pipeline), and no digibeectl TOKEN can be granted `LOG:READ` /
`MESSAGE:READ` — the Monitor routes answer 403 to every token without them.
So `digibee:monitor:login` opens the realm's IdP sign-in (the app's `/login` is
the password form this realm does not use) in a persistent Chromium profile and
keeps the `authorization` + `apikey` headers of the first Monitor call;
`digibee:logs` replays them. Three rules hold it together:

- **A closed list of read routes** (`DigibeeMonitorClient::ROUTES`) — the session
  is the person's whole role, production deletes included. Routes were read off
  the web app (DevTools, and the public bundle's `logsExport` chunk), so they are
  as undocumented as the design ones.
- **The commands never run on the server**: both refuse in production, and the
  workstation session is a 0600 file under `storage/app/private/digibee-monitor/`,
  never `.env`. The server has its OWN session since 2026-11-06, sent from an
  admin's browser — see "The server's session" below.
- **Everything printed is redacted first** (`LogRedactor`), and redacted means
  CREDENTIALS. Production logs and execution payloads carry consumer
  `Authorization: Basic` headers — including as JSON *inside a JSON string*,
  with escaped quotes, which is what the first version of the key rules missed.
  They also carry customers' CPF/CNPJ, e-mail and phone, which were masked
  until 2026-12-16 and are no longer, by the owner's decision: "todas as
  leituras de logs da Digibee escondem dados como CPF, CNPJ e afins. Isso está
  inviável para análise agentica ou mesmo humana" — an order looked up by a CPF
  came back reading `[cpf]`. Credentials stay masked ("Continuam mascaradas").
  The personal-data rules still exist behind `new LogRedactor(maskPersonalData:
  true)`, for the one surface served outside Leo (the Split Fiscal board's
  magic link, `ppr/rules/split-fiscal-dashboard.md`); the container builds the
  default, so every log reader gets credentials-only. Don't turn it back on
  for a log reader without asking the owner.
  **A key is read as WORDS** (`LogRedactor::isSecretKey()`): an exact list of
  spellings let `accessToken`, `clientSecret`, `api-key`,
  `Ocp-Apim-Subscription-Key`, numeric passwords, a Java map's `apikey=` and a
  form body's leading `client_secret=` through until 2026-12-05 (found in
  review, not in an incident), and the stored rows and files were re-redacted
  by migration. `access` + `key` is deliberately NOT a secret: Split Fiscal's
  `invoiceAccessKey` is the public NF-e key its references are built from. The
  "leaves alone" dataset in `DigibeeMonitorLogsTest` is what holds that line.

The executions route filters and pages **on the platform**, with the tab's own
keys (captured 2026-11-04): `filters.pipelineName` + `searchType: "EXACT"` (the
only type seen), `filters.payloadSearch` (free text over the payloads — an order
id, a SKU), and `pagination.cursor` = the previous page's
`pagination.nextCursor`. A page is at most 100, and a busy hour runs into the
thousands, so a client-side filter over one page answers the wrong question —
which is what `--pipeline` did before it went server-side. `--pages` follows the
cursor with the window fixed once: a cursor belongs to the query that issued it.

The Pipeline Logs tab is the same body on `POST /monitor/api/v1/pipeline-logs`
with the text under `filters.logMessage` (`--lines`, `--message`). A record is
one log line: `body`, `severityText`, `attributes.pipeline.key` (the execution
to open with `--key` — absent on the platform's own lines, e.g. a consumer
draining on SIGTERM). Its `total` is capped at 10000, so it is printed as
`10000+`. Where personal data IS masked, its keys are matched anywhere in the
key name: a real `"CpfCnpj"` went through while only the bare `cpf`/`cnpj`
were listed.

The `/digibee-logs` skill (`ppr/processes/digibee-logs/SKILL.md`) is the
recipe on top: both searches (`--message` and `--search`), at most 10
executions opened with `--key`, a report in Portuguese. Its `allowed-tools`
admits only `php artisan digibee:logs` — the login stays the person's to run.

The window is `--since`/`--until`, each either how long ago (`6h`) or a date on
the LOCAL clock (`app.display_timezone`: `03/11 14:00`, `2026-11-03 14:00`),
sent as UTC; it is read once in `handle()`, so every page and the report agree
on it, and an unreadable value is refused instead of falling back to an hour.
The executions route caps `total` at 10000 too, and a busy pipeline runs in
bursts — `evt-send-estoque-vtex` had 0 executions in 14:00–14:06 and 580 in
14:00–14:09 — so an empty short window is not, alone, a sign of a bug.

`--collect=<file>` is the report path: it runs either search, opens EVERY
matched execution (`executionLogsMany()`, a pool of 5 — the pool does not
retry, so a failed export is asked again one by one, and one the platform will
not export becomes `unreadable` instead of ending the run) and writes one JSON
file under `storage/app/private/digibee-monitor/reports/`, `0600`. 500
executions took 1m47s; one run opens at most 1000. Everything it writes is
redacted twice: each string first, at its own escaping level (a payload's body
is often JSON in a string in a string — one escape deeper than the key rules
reach once encoded), then the encoded document. Every `--json` output, and
everything the MCP server below answers, goes through that same
`LogRedactor::json()`. The search-and-open work lives in
`ExecutionCollector` (find, then open the union) and the window parsing in
`MonitorTime`, shared by the command and the MCP server so a window typed in
either means the same two instants.

#### The server's session — "Sessão Digibee", sent from the admin's own browser

By the user's decision (2026-11-06), so that people with no Claude and no
local install can search logs from iSol, the server holds a Digibee session of
its own. The realm signs in ONLY through SSO (Entra via FusionAuth): there is
no reCAPTCHA and no password expiry on that path — an earlier note here said
otherwise about the password form, which this realm does not use. What does
hold: the JWT has a fixed 24h `exp`, the web app has no refresh flow, and the
IdP's `redirect_uri` belongs to Digibee's client (it lands on
`www.godigibee.io/oauth`), so no web app of ours can receive the code itself.

**A browser ON the server came first and was removed the same day.** It worked
mechanically (headless Chromium, a loopback bridge, the screen streaming it),
and Entra's Conditional Access refused the sign-in from the droplet. The
admin's own browser is a device Entra already trusts, so the session comes
from there instead, through a bookmarklet. Don't bring the server browser back
for this realm, and don't plan silent renewal on the server: both need Entra to
accept the droplet.

- **Where the session is, measured on the live app (2026-11-06):** the
  script-readable `userData` cookie on `www.godigibee.io` (JSON: `token` holds
  the one JWT, plus `email`, `realm`, dates), and the `apikey` it sends is the
  public `window.runtimeConfig.API_KEY`. Its CSP allows inline script (so a
  bookmarklet runs) but `connect-src` forbids a `fetch` to us, and it sends no
  Cross-Origin-Opener-Policy — so the handover is `window.open` +
  `postMessage`, which neither governs.
- **`SessionBookmarklet`** builds it: it opens `/digibee-session/import`, waits
  for `isol-digibee-ready` FROM that window and iSol's origin, and answers
  `isol-digibee-session` (JWT + apikey only, never the cookie's e-mail) to iSol's
  origin only. Nothing travels in a URL. The code holds no `%` or `#`, which a
  `javascript:` URL decodes or cuts. `digibee-session-import.js` is the other
  half and accepts only its opener at the Digibee origin. It re-announces
  "ready" on every load, so a window that went through iSol's login first still
  receives the session.
- **`ImportDigibeeSession` trusts nothing about where it came from:** the JWT's
  `realm` must be ours, ≥10 minutes must be left, and one production
  executions read must succeed, before anything is stored. A refusal keeps the
  session already held.
- Stored in `digibee_monitor_sessions`, `encrypted` casts, with the admin who
  sent it; rows are kept as the record of whose identity the server read
  Digibee with. For now that identity is the user's own (their call); a
  dedicated read-only Digibee user is the better end state. Renewal is a click
  on the bookmarklet, about once a day.
- The capture rule both browser scripts share (`scripts/lib/digibee-session-capture.mjs`)
  stays with the workstation login: a `/monitor/` or `/runtime/` call carrying
  both headers, and `/oauth` is still the login. Navigating away from it
  aborted the code trade, which is why every workstation sign-in timed out
  while the window looked signed in (fixed 2026-11-05).

#### Reading with it — the iSol `/mcp` tools

Who: the **Integrations** module, any level (the user's call, 2026-11-06).
Searching and collecting are reads, so a Leitor may. The "Logs Digibee" screen
(`/digibee-logs`) that shared this core was removed on 2026-12-03; the tools
stayed, and the Split Fiscal sync still reads with the same session.

**One core, two surfaces.** `LogQuery` (one question, its window fixed once)
and `LogSearch` (count / find / collect / one execution) are what the local
`digibee:mcp` and the iSol `/mcp` tools call. `LogsTools` is
shared by BOTH MCP servers; what differs is injected: `SessionSource`
(`WorkstationSession` → the 0600 file and the "run digibee:monitor:login"
instruction; `ServerSession` → the stored row and "an admin renews it at
/digibee-session"), `ReportStore` (`FileReportStore` → workstation files;
`ServerReportStore` → a `DigibeeLogReport`, named by uuid) and
`$searchSeconds`.

- **The `/mcp` search is bounded by TIME** (`DigibeeLogTool::SEARCH_SECONDS`,
  30 s, at most 5 pages per source): it answers inside an HTTP request and the
  droplet's PHP/nginx timeouts are not ours to assume. It opens in rounds of 25
  and names the rest `not_opened`, telling the model to split the window.
  `allowTime()` only RAISES an existing `max_execution_time`: where there is
  none (CLI, worker, tests), `set_time_limit()` would IMPOSE one on the whole
  process, and that is how it first killed the test suite at 90 s.
- **Every read reaches Digibee as one account**, so: each one is recorded with
  who asked (`DigibeeLogLookup`), and is rate-limited per caller (the tools'
  `PER_MINUTE`). Report files are written redacted to the private disk.
- **A missing session is the admins' problem, and they are told**:
  `ServerSession` e-mails (`DigibeeSessionExpiredMail`, queued) at most once a
  day per lapsed session, and the model is told that an admin renews
  it — never the workstation instruction. WHO is e-mailed is
  `services.digibee.monitor.session_alert_to` (`DIGIBEE_SESSION_ALERT_TO`,
  comma-separated); empty means every admin. Production sets it to the one
  person who renews the session (since 2026-11-30).
- Reports, their files and the lookups are pruned after 10 days (`model:prune`,
  daily), the platform's own production retention.

#### Data Streaming capture — a proof of concept toward a session-free reader

No digibeectl TOKEN can read logs (the token screen offers no `LOG:READ`,
`MESSAGE:READ` or `EXPORT:READ`, re-checked 2026-12-03), so the one official
machine path is Digibee's **Data Streaming** (Settings → Data streaming,
`data-streaming-manager` role): it PUSHES logs and completed executions to
Datadog, Splunk or New Relic. Its Splunk option takes a full Endpoint URL and a
token we choose, so it can point at iSol. By the user's decision (2026-12-03) a
minimal capture comes first, to measure what is sent before any ingestion is
specified: record shape, gzip, batch size, test and prod mixed, volume. None of
that is documented, and Digibee's GitBook assistant says so when asked.

- `POST /services/collector{/tail}` (`DigibeeStreamCaptureController`,
  `routes/digibee-stream.php`, mounted like `/mcp`: no `web` group, no session,
  no CSRF). HEC's own path and answers (`{"text":"Success","code":0}`, `401
  {"code":4}`), and `GET` answers HEC's tokenless health check — logged, since
  whether Digibee checks is one of the questions.
- **Off unless `DIGIBEE_STREAM_CAPTURE_TOKEN` is set** (encrypted in
  production): both routes 404 without it. The scheme of `Authorization` is NOT
  checked, only the value, and the scheme is recorded — a refusal logs it.
- `CaptureDigibeeStreamBatch` writes ONE file per request under
  `storage/app/private/digibee-stream-capture/{date}/`, through
  `LogRedactor::json()`. The body is never refused for its shape: un-gzipped if
  it says or looks gzipped, split into the JSON values it concatenates (HEC is
  objects back to back, not an array), else kept as redacted text; a body that
  will not inflate keeps only its size and first 16 bytes. `body_missing` flags
  a Content-Length that arrived without a body (PHP `post_max_size` or nginx).
- `DIGIBEE_STREAM_CAPTURE_MAX_BYTES` (200 MB) caps the total written, counted
  in the cache; past it, batches are acknowledged and dropped, so the sender
  does not retry them forever.

It is a measuring instrument, not a feature: nothing reads these files. It ran
once, on 2026-12-03, and the user then dropped the idea of ingesting the stream
(a spec written from that run was deleted the same day). Three of its findings
still hold:

- **~3,760 executions and ~32,000 log lines a minute** on a weekday afternoon:
  the 200 MB cap filled in two minutes. Anything reading this stream filters
  per record BEFORE redacting or storing.
- **The redactor missed `?apikey=` in a URL** (the platform echoes a caller's
  `absoluteURI`). `LogRedactor` now masks a secret key in a query string too,
  and `split-fiscal:rederive` ran over the stored rows by migration.
- **The token stopped matching at 19:28 UTC from Digibee's side** (a rolling
  change across its three collector replicas) and re-pasting it did not fix
  it, while the stream's status read `down` even when every batch got a 200.
  Neither the status nor a refusal-free log proves the stream is alive; only
  batches arriving do.

#### `digibee:mcp` — the same reads for a chat client, on stdio, local only

Claude Desktop on Windows starts `wsl.exe -d Ubuntu-24.04 --cd <repo> php
artisan digibee:mcp`; `LogsMcpServer` speaks newline-delimited JSON-RPC on
stdin/stdout (reusing `App\Mcp\JsonRpc`/`ToolResult`/`Arguments`, not the iSol
server, which is HTTP and per-`Actor`). It reads with the WORKSTATION session —
a person's whole role, whose sign-in needs their browser — so that session
stays on their machine; the iSol `/mcp` serves the same four tools with the
server's session instead (above). Four tools (`LogsTools`): count (no opening), search
(collects everything, saves the report, answers a `ReportDigest` — aggregates
plus a timeline capped at 60, since a chat has no jq), query a saved report by
its bare name (a path in it is refused), and one execution's log.

- **stdout is the protocol and nothing else**: `display_errors` goes to stderr,
  and a failure is logged, never printed — a stray line is a corrupt frame.
- **The session is re-read on every call**, so a person signing in again
  mid-conversation needs no restart.
- **Every failure to reach Digibee ends in the login instruction**
  (`LogsTools::LOGIN_HOWTO`), by the user's decision: a session that died
  mid-day answers 401, 403 or a dropped connection, and signing in again is
  cheap. `digibee:logs` prints the same hint.
- **A report file is named after the pipeline and a HASH of the term** — the
  term may be a CPF.
- **A test helper name is global**: `mcpCall()` already exists in
  `McpServerTest`, and redeclaring it is a fatal error for the WHOLE run, not
  just the file — the new file's helpers carry a `digibeeMcp` prefix.

Two performance traps, both measured on a 100-execution listing: an unanchored
e-mail regex is quadratic on the base64 blobs payloads carry, and the Symfony
console formatter parses every `<…>` of the SOAP payloads as a style tag —
platform text is written with `OUTPUT_RAW` (or `OutputFormatter::escape`).

#### The redaction line: names and expressions are vocabulary, addresses are not

`App\Support\Digibee\ParamRedactor`. Double Braces expressions survive verbatim,
including `{{ global.url-base-viasoft }}` and every `accountLabel` — those are
NAMES, they are the most instructive thing in the corpus, and an invented
`global.*` passes validation and dies at runtime. Booleans, numbers and short
bare words (`POST`, `UPDATE`, `UTF-8`) survive as the allowed-value sets the
cards describe in prose. Anything that addresses a machine becomes `<endpoint>`
— our export contains literals like `10.158.1.37`, and a prompt is the wrong
place for the internal network's shape.

A pipeline `CredentialScrubber` flags is **skipped whole**, never redacted
around: a pipeline that would fail the generator's own validation is not a
pipeline to teach from. Eight of 201 are skipped today, which is itself worth
knowing.

**Auditing that list is what found the scrubber's false positives**, and they
mattered well beyond this corpus — the same class runs inside
`DigibeeFlowspecValidator`, so a GENERATED pipeline tripping one failed every
correction attempt of the generator iSol had then (and would fail
`validate_digibee_flowspec` today). Two rules were too loose:

- **A key was sensitive if a sensitive word appeared anywhere in it**, so
  `lastPasswordUpdate` (a date), `authorizationDate` (a date) and `tokenUrl` (an
  endpoint) all read as credentials. `DESCRIPTIVE_KEY_SUFFIXES` excuses a key
  that DESCRIBES a credential — one ending in `date`, `at`, `url`, `update`, `id`
  and friends — while `password` and `apiKey` still land, since neither ends in
  one.
- **Any non-`{{` string counted as a value**, so a JOLT spec's mappings did too:
  the values in a `transformSpec` are the NAMES of the fields being mapped
  (`payment.authorizationToken`, `=split('T',@(1,orderDate))`). `isLiteral()`
  now also excuses a JOLT operation, a date, and a bare field path — a path only
  when it carries a `.` or `[`, so a 32-character API key with no punctuation is
  still a literal.

What it does NOT try to settle is a long `eyJ…` blob sitting in mock data: a
VTEX order `handle` is base64 JSON and indistinguishable from a JWT. Flagging it
costs that pipeline its place in the teaching corpus, which is the cheaper half
to lose.

**An expression does not launder a literal address sitting beside it.** "Contains
`{{`" was checked first and answered for the whole string, so
`https://leomadeiras.freshservice.com/api/v2/attachments/{{ message.id }}`
survived intact on the first real pull. The scheme and host are stripped now and
the path and the expression stay, which keeps the composition legible.

One accepted residual remains: a URL composed from a GLOBAL keeps its path
(`{{ global.url-base-promob }}/Promob.Integration/api/...`). There the host is
already abstracted behind the global, the path teaches the composition pattern,
and treating names as vocabulary was the explicit call.

#### Traps already paid for

- **`\R` is a BYTE class outside UTF mode, and `0x85` is the third byte of `✅`.**
  Digibee prints ✅ in the "Supports DB" column of every parameter table, so
  `preg_split('/\R/')` tore each table apart at its first checkmark and only the
  fragment still holding `<table` was ever parsed: REST V2 produced ONE
  parameter instead of twenty, silently. Anything walking this corpus line by
  line spells the break out (`ConnectorCardBuilder::LINE_BREAK`).
- **`llms-full.txt` is not the shortcut it looks like.** 702 KB against the
  corpus's ~4.9 MB, about 100 pages, and it does NOT contain the connector
  parameter tables — the one thing this whole feature is for. The per-page `.md`
  fetch driven by `llms.txt` (581 pages, ~2 min) is the real source.
- **A PARTIAL sync must MERGE the manifest.** `--section`/`--limit` used to
  write only their own subset, which left a 581-page corpus indexed as one page
  and every connector card reporting its page as missing. A FULL run still
  replaces it, because a page Digibee retired has to stop being listed.
- **A connector page writes its parameters three different ways** — an HTML
  `<table>`, a Markdown pipe table, and a bullet list of `* **Name:** …`. A
  builder that understood only the first produced no card at all for For Each,
  JSON Generator, File Writer and JWT, four of the most used components in our
  own pipelines. The bullet fallback is last-resort and needs three bullets, so
  a two-item list of subpipelines is not mistaken for a reference.
- **A card with no parameters is kept AND reported.** Block Execution genuinely
  takes none ("doesn't have any specific configuration to function"), and a
  parsing regression looks identical from inside the builder — so it goes in the
  report every time rather than being decided silently either way. With no
  groups, `ConnectorCard::toPrompt()` prints the summary and claims nothing.
- **The pipeline export PRUNES; the docs mirror does not.** A deleted or
  renamed pipeline is simply never overwritten again, and
  `IndexPipelineVocabulary` walks the directory with no manifest to filter by —
  so it keeps teaching from a pipeline that stopped existing (two files from a
  June snapshot were still being indexed in September). The docs sync can afford
  to leave a retired page on disk because the manifest every reader iterates
  stops listing it; there is no manifest here, so the file has to go. Pruning
  runs **only after a clean pull**: a pipeline this run could not reach is
  indistinguishable from one that was deleted.

#### The caderno is a second consumer, never the storage

`digibee:docs:import` publishes the corpus as a caderno linked to the "Digibee
(iPaaS)" Solution, so the manual is searchable and attachable like every other
body of documentation. It reads the same files the cards do and neither reads
the other, so a broken import cannot take the flowSpec reference down with it.

- **The tree comes from the URL path**, the only hierarchy Digibee publishes. 49
  of those levels have no page of their own and become empty section pages; 33
  pages sit deeper than `DocumentationPage::MAX_DEPTH` and are collapsed onto
  the deepest ancestor that fits, carrying the skipped ancestry in their title —
  the same rule as `ImportGitbookSpace`.
- **A page is matched by title WITHIN ITS PARENT.** 17 titles repeat across the
  corpus (every Release Notes month is "August") and none collide under the same
  parent, so the pair is unique and a re-import updates 630 pages in place.
- **Figures are dropped, not rehosted.** The images are `/files/{id}` references
  that GitBook does not serve at that path (verified: 404). The real bytes come
  from a CDN URL only the rendered HTML carries, so rehosting would mean
  fetching all 581 pages a second time as HTML — for a copy whose job is reading
  and searching. A broken image on every other page is the worse of the two, and
  every page opens with a hint linking the original.
