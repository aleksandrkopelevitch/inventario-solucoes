# Split Fiscal — a visual dashboard of the SAP ⇄ Digibee ⇄ PromobERP flows

> **Shipped 2026-12-02. Historical document.** It records the intent and the
> decisions, and is not kept in sync with the code. What the app does today is
> in `ppr/rules/split-fiscal-dashboard.md` and the README section
> "Funcionalidades" ("Split Fiscal").

Status: **implemented; flows validated against the project's API document** · revision 4 · 2026-12-02 · history in §10

iSol already reads Digibee execution logs ("Logs Digibee", `/digibee-logs`),
but that screen is a search tool for people who know what a pipeline is. The
**Split Fiscal** integration is followed by people who do not: finance and
fiscal staff at Leo, and the PromobERP vendor's team. They need to see, at a
glance, whether notes and settlements are flowing between SAP and PromobERP,
and the technical ones among them need to open what was actually sent and
answered.

This spec adds a dashboard at `/split-fiscal` (Leo accounts, Entra SSO) and on
a magic link (`/public-split-fiscal/{token}`, people outside Leo), fed by a
local copy of the five pipelines' executions that a scheduled command refreshes
every five minutes, plus a refresh-now button that cannot fire more than once
every ten seconds.

---

## 1. Where we start

| piece | today |
|---|---|
| `DigibeeMonitorClient::executions()` | the Executions tab of the Monitor: one pipeline (`EXACT`), a window, pages of 100, each record carrying `payload.request`, `payload.response`, `execution.elapsed_time_ms`, `pipeline.key`/`name`/`version` |
| `ServerSession` | the session an admin sends from their own browser ("Sessão Digibee"), ~24h; when it is missing the admins are e-mailed once per lapse |
| `ExecutionCollector::statusCode()` | the response code a pipeline answered, read from `payload.response.code` |
| `LogRedactor::json()` | masks credentials, CPF/CNPJ, e-mail and phone — twice, at each escaping level |
| `PublicLink` | magic link for a screen with no record of its own (`subject` + opaque token); today the solutions spreadsheet |
| `x-ui.public-link` | the generate / copy / revoke control both existing magic links use |
| `marker-poll.js` | the one polling loop (`data-ak-poll`) |
| `entra.silent` + `auth` group | how `/docs` lets ANY Leo account in, signing it in through Entra without a click |

The five pipelines of Split Fiscal:

| pipeline | RF | process | kind | from → to |
|---|---|---|---|---|
| `promoberp-nota-entrada` | RF01 | Nota fiscal de entrada (remessa) | ida | SAP (CPI) → Promob ERP `IncomingInvoices` |
| `promoberp-nota-entrada-retorno` | RF05 for RF01 | same | retorno | Promob ERP → SAP CPI `/sps/ProcessInvoiceStatus` |
| `promoberp-nota-servico-status` | RF02/RF03 | Nota fiscal de serviço (NFS-e) | ida | SAP (CPI) → Promob ERP `InvoiceService` |
| `promoberp-nota-servico-status-retorno` | RF05 for RF02/RF03 | same | retorno | Promob ERP → SAP CPI |
| `promoberp-baixa-titulo` | RF04 | Baixa de título | ida | SAP (CPI) → Promob ERP `ReceivedPayments`; no return exists |

Source: "Projeto Split • APIs de Integração Fiscal (Promob ERP /
LeoSobMedida)", the caderno `integracoes-cyncly` (§10). Two facts from it shape
the screen:

- **An `ida` success is an ACK, not a posting.** The ERP validates, queues and
  answers `{"success": true}`; whether the note was actually posted, imported
  or deleted comes later, through the `-retorno` pipeline (RF05).
- **The returns do not run in production.** Between 22/11 and 02/12/2026 neither
  `-retorno` pipeline had a single execution, and nothing reached
  `/sps/ProcessInvoiceStatus`. The board has to SAY that, not draw a quiet zero.

## 2. Decisions

1. **The dashboard reads a local copy, never Digibee directly.** A page view on
   a magic link must not spend the one Digibee session the server holds, and a
   page must still render when that session has lapsed. The copy is
   `split_fiscal_executions`, one row per execution, keyed by the platform's
   execution key — so a re-read is an upsert and never a duplicate.
2. **A scheduled command fills it every five minutes** (`split-fiscal:sync`,
   `everyFiveMinutes`, `withoutOverlapping`, `onOneServer`). Each run asks the
   Executions route once per pipeline over the window since the last
   successful run, minus a ten-minute overlap (an execution that finished late
   still lands), paging up to 20 pages of 100. The first run looks back three
   days.
3. **The refresh button runs the same sync, inline, behind a GLOBAL ten-second
   cooldown.** "Not more than once in ten seconds" is a property of the
   Digibee account, not of one browser: two people (or one person with two
   tabs, or a magic-link visitor) pressing it share the cooldown
   (`Cache::add` with a 10 s TTL). The browser mirrors it — the button comes
   back disabled with a countdown — but the server is what holds the line.
   A run already in progress (the schedule's, or another click's) is not
   started twice: both callers take the same `Cache::lock`.
4. **Inline, not queued.** An incremental window is five requests of a few
   hundred milliseconds; the person pressed a button and is looking at the
   screen. Queueing would add a poll loop to deliver what the request can
   answer in ~2 s. The lock's TTL and the 20-page ceiling bound the worst case.
5. **Payloads are stored REDACTED**, through the same `LogRedactor::json()`
   as every other Digibee surface. Nothing unredacted is written to the
   database, so nothing unredacted can leak from any screen built on it, the
   magic link included.
6. **Who sees it:**
   - **Leo staff: any account**, signed in through Entra like `/docs`
     (`entra.silent` + `auth`). It belongs to no module, like the ecosystem
     map, so it sits in the module crawl's open list.
   - **Outside Leo: the magic link** (`PublicLink::SPLIT_FISCAL`). The token is
     the whole authorization. The same board, the same payload detail, the same
     refresh button.
   - **Generating and revoking the link: admins** (`SplitFiscalExecutionPolicy::share`),
     from a "Compartilhar" dropdown on the internal screen, built on
     `x-ui.public-link`.
7. **The process map is configuration, not code** (`config/split_fiscal.php`):
   which pipeline belongs to which process, which step it is (`ida` /
   `retorno`), which system SENDS and which RECEIVES, the reference templates,
   and which payload keys are never stored.
7a. **An `ida` success is labelled "Aceitas"**, with a line under the lane
   saying it means "received and queued"; a `retorno` success is "Sucesso".
   A `retorno` with no execution in the period shows an amber notice that the
   ERP sent no result back and SAP therefore does not know whether the note
   was posted.
7b. **The NF-e / NFS-e `xml` is never stored**, only its size ("[omitido:
   48.211 caracteres]"). The NF-e carries the recipient's CPF, address and phone
   as bare digits the redactor cannot recognise, and the NFS-e is Base64; both
   would otherwise be served on the magic link. The whole payload stays
   readable in "Logs Digibee".
8. **Payload detail is local.** "Ver envio e resposta" opens a dialog with the
   stored request and response, pretty-printed (a JSON string holding JSON is
   decoded one level for reading). It never calls Digibee. The full execution
   log stays on "Logs Digibee", which is linked from the dialog for an account
   that reads the Integrations module.
9. **Retention: ten days**, Digibee's own production retention (`model:prune`,
   daily), the same rule as the reports.

## 3. Data

### `split_fiscal_executions`

| column | |
|---|---|
| `execution_key` | unique — the platform's `pipeline.key` |
| `pipeline`, `pipeline_version` | |
| `executed_at` | the record's `timestamp`, UTC, indexed with `pipeline` |
| `status_code` | `payload.response.code` (or `statusCode`, `status`…), else the wrapped `error.code` ("Erro · 400"), when the pipeline answered one |
| `outcome` | `success` / `error` / `unknown` (`SplitFiscalOutcome`) |
| `elapsed_ms` | |
| `reference` | the first complete template of the step's `reference` list: "NF 5600-98 · pedido 10" (number-série, as the ERP itself names a note in its errors), "Pedido 10 · parcela 001", "Chave 3126…" |
| `detail` | (separate migration, added after the first push) the main message, success or not, joined with its CAUSE after an em dash: the answer's `message` + the ACK's `details[].message` or the `error` block's `body` list ("Erro na atualização do pedido — Geral: Nota fiscal já importada! Nota: 6218-98"); otherwise the business-rule list's `message`, or a return's RF05 processing `message`. Shown once when one part only repeats the other |
| `request`, `response` | opened (JSON in strings decoded), `xml` omitted, redacted |

**Outcome**, from the contract's shapes (sections 4.4 and 5–8):

- a `code` ≥ 400 is an error, 2xx/3xx a success;
- without a code: `"success": false` / `true` (the ACK), a LIST with a
  `{"type": "Error"}` item (the ERP's business-rule refusal: "Geral: Título já
  está pago."), `messageType: error`, an `error`/`errors` key, or the same
  inside a wrapped `body`;
- a `retorno` is decided by its REQUEST too: RF05 carries the ERP's processing
  `success`/`message` there, and a failed processing is an error even when
  delivering it to SAP worked;
- anything else is `unknown` ("Sem confirmação"), amber, never a guessed green.

The cards group errors by `detail`'s family — long numbers folded to "…" ("Principais erros", top three per step),
which is the error catalogue of the API document's §9.3, live. The feed's
search box matches the reference AND the detail.

### `split_fiscal_syncs`

One row per run: `trigger` (`schedule` / `button`), who pressed it (user, or
null on the magic link and the schedule), the window, `fetched`, `truncated`
(a pipeline still had pages past the ceiling), `error`, `started_at`,
`finished_at`. It is what the board's "Atualizado há 2 min" reads, and the
record of every read made with the server's session.

## 4. The screen

One body (`x-split-fiscal.board`) on two shells — the main layout at
`/split-fiscal` and the public shell on the magic link — differing only in the
URLs it is handed (`SplitFiscalUrls`, the same idea as `ReaderUrls`).

From top to bottom:

1. **Header** — "Split Fiscal", what it is in one sentence, the freshness
   ("Atualizado há 2 min · automático a cada 5 min") and **"Atualizar agora"**.
   When the server session has lapsed, a notice says the data may be stale
   and that an admin has been told.
2. **The three systems** — big SAP, Digibee and PromobERP marks in a row, with
   the period's totals under each ("enviou 120", "intermediou 240",
   "recebeu 118").
3. **One card per process** (Nota fiscal de entrada, Status da nota de
   serviço, Baixa de título). Each step is a lane drawn between the two logos
   it connects, THROUGH Digibee, with dots travelling in the direction the
   data goes — green while the step's last execution succeeded, red when it
   failed, amber when unconfirmed. Under each lane: total, successes, errors,
   average time, and when it last ran ("há 3 min"). A step that never ran in
   the period says so instead of showing zeros next to a moving arrow.
4. **Atividade** — executions per hour across the period, successes and errors
   stacked, so a stopped flow or a burst of errors is visible without reading.
5. **Últimas execuções** — a feed, newest first: time, process and step, the
   two logos with an arrow, the reference, status chip, duration, and a
   **"Ver envio e resposta"** button. Filters: period (24 h, 3 dias, 7 dias),
   process, status (todas / só erros / sem confirmação) and a reference
   search. 25 per page.

The board polls itself every minute (`data-ak-poll`, a version token in the
URL): the endpoint answers nothing until a newer sync has finished, so an idle
screen costs one indexed query a minute and never re-renders for nothing.

Motion respects `prefers-reduced-motion`.

## 5. Routes

| route | name | who |
|---|---|---|
| `GET split-fiscal` | `split-fiscal.index` | any account (`entra.silent`, `auth`) |
| `GET split-fiscal/board` | `split-fiscal.board` | same — the poll |
| `POST split-fiscal/refresh` | `split-fiscal.refresh` | same, `throttle:split-fiscal-refresh` |
| `GET split-fiscal/executions/{execution}` | `split-fiscal.executions.show` | same — the payload dialog |
| `POST` / `DELETE split-fiscal/share` | `split-fiscal.share` / `.unshare` | admin |
| `GET public-split-fiscal/{token}` | `public.split-fiscal` | the token |
| `GET public-split-fiscal/{token}/board` | `public.split-fiscal.board` | the token |
| `POST public-split-fiscal/{token}/refresh` | `public.split-fiscal.refresh` | the token, throttled per IP |
| `GET public-split-fiscal/{token}/executions/{execution}` | `public.split-fiscal.executions.show` | the token |

`throttle:split-fiscal-refresh` (6/min per account or IP) sits in FRONT of the
global ten-second cooldown: the cooldown protects Digibee, the limiter protects
the server from one client hammering a button that is answering "aguarde".

## 6. Code

| piece | role |
|---|---|
| `config/split_fiscal.php` | pipelines → process, step, from, to; reference keys; environment; lookback; overlap; cooldown |
| `App\Support\SplitFiscal\SplitFiscalFlows` | reads that config: processes, steps, systems |
| `App\Support\SplitFiscal\ExecutionOutcome` | outcome + reference from a raw execution record |
| `App\Actions\SplitFiscal\SyncSplitFiscalExecutions` | the lock, the window, the five reads, the upserts, the sync row |
| `App\Console\Commands\SplitFiscalSyncCommand` | `split-fiscal:sync`, scheduled |
| `App\Services\SplitFiscal\SplitFiscalBoard` | the board's numbers: per-step stats, per-system totals, hourly activity, the feed |
| `App\View\Components\SplitFiscal\Board` | the updatable slot |
| `SplitFiscalController` / `PublicSplitFiscalController` | the two surfaces |
| `resources/js/modules/cooldown.js` | `data-ak-cooldown-until`: a button disabled with a countdown until a server-given instant |

## 7. What it does not do

- It does not correlate an `ida` with its `retorno` execution. The key both
  carry is `invoiceAccessKey` for RF01 only — the NFS-e `ida` has none — and
  no return runs in production yet (§2). Until then each execution shows its
  own reference, which is searchable.
- It does not open execution logs. That is "Logs Digibee", for the people who
  read the Integrations module.
- It does not alert. A failure is visible on the board; e-mailing someone on
  errors is a separate decision about who is on call.

## 8. Tests

`tests/Feature/SplitFiscalDashboardTest.php`: the sync stores redacted
payloads, upserts instead of duplicating, derives outcome and reference, and
moves the window; the button refuses inside ten seconds whoever pressed first;
a missing session records a failed sync and the board still renders; the
magic link serves the board, the poll, the refresh and the payload, and stops
on revoke; share/unshare are admin-only; the poll answers nothing until a newer
sync exists; the routes are in the crawl's open list.

## 9. Validated against the API document

Revision 1 was written without production payloads and named three
assumptions. The project's API document (§10) settled them:

1. **Directions** — confirmed: every `ida` is SAP (CPI) → Promob ERP, every
   `-retorno` Promob ERP → SAP CPI, and RF04 has no return.
2. **References** — the contract's fields (`invoiceNumber`, `invoiceSerie`,
   `order`, `installment`, `invoiceAccessKey`) replaced the guessed key list.
3. **Outcome** — the ACK (`success`/`details`), the business-rule list and RF05
   are read as described in §3.

The one question left open here — the real wrapper the Executions route puts
around `payload.response` — was settled in production by revision 4 (§10):
the message, the verdict and the status code are searched under any wrapper.

## 10. History

- **Revision 1** (2026-12-02): first version, directions and payload shapes
  assumed.
- **Revision 2** (2026-12-02): validated against "Projeto Split • APIs de
  Integração Fiscal (Promob ERP / LeoSobMedida)". Processes renamed (remessa,
  NFS-e), `kind` ida/retorno, contract-based outcome and references, the
  `detail` column and the cards' "Principais erros", `xml` never stored, and
  the missing-return notice.
- **Revision 3** (2026-12-02, after the user's review): the page reads
  systems → big numbers → filters + feed → process cards + activity (three
  slots); filtering and paging land on `#ultimas-execucoes`; every row shows
  its main message (success too), the errors grouped by family in the cards;
  the dialog's response reads "o que a Promob devolveu à Digibee"
  (`systems.*.phrase`); the "Compartilhar" popover is no longer clipped.
- **Revision 4** (2026-12-02, production): rows the first version stored
  kept a bare reference ("6218"), no message and the NF-e XML, because the
  sync never re-reads them; and the message rules missed the ERP's list under
  an unexpected wrapper key. One derivation (`ExecutionReading`) for the sync
  and the new `split-fiscal:rederive`, run once by a data migration; the
  message, the verdict and the status code are searched under any wrapper.
  Then, from the user's paste of the real answer (`{"message": "Erro na
  atualização do pedido", "error": {"code": 400, "body": [ERP list]}}`): the
  generic message is joined with `error.body`'s ("… — Geral: Nota fiscal já
  importada! Nota: 6218-98"), the code read from `error.code`, and a second
  re-derivation migration applies it.
