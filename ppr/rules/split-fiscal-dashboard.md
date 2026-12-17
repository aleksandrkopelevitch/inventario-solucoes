---
description: "The Monitoramento Digibee boards (Split Fiscal, SVL ⇄ ERP, VTEX): local copy, redaction, refresh cooldown"
paths:
  - "config/split_fiscal.php"
  - "config/svl_erp.php"
  - "config/vtex.php"
  - "app/Enums/DigibeeBoard.php"
  - "resources/views/components/layouts/rail-group.blade.php"
  - "tests/Feature/SvlErpBoardTest.php"
  - "tests/Feature/VtexBoardTest.php"
  - "app/Support/SplitFiscal/BoardTable.php"
  - "resources/views/split-fiscal/table.blade.php"
  - "tests/Feature/DigibeeBoardMcpTest.php"
  - "app/Mcp/Tools/Monitoring/**"
  - "app/Support/SplitFiscal/**"
  - "app/Actions/SplitFiscal/**"
  - "app/Services/SplitFiscal/**"
  - "app/Console/Commands/SplitFiscalSyncCommand.php"
  - "app/Console/Commands/SplitFiscalRederiveCommand.php"
  - "app/Console/Commands/SplitFiscalRollUpCommand.php"
  - "database/migrations/*split_fiscal*.php"
  - "app/Http/Controllers/SplitFiscalController.php"
  - "app/Http/Controllers/PublicSplitFiscalController.php"
  - "app/Http/Requests/SplitFiscalBoardRequest.php"
  - "app/Models/SplitFiscal*.php"
  - "app/Policies/SplitFiscalExecutionPolicy.php"
  - "app/Enums/SplitFiscalOutcome.php"
  - "app/View/Components/SplitFiscal/**"
  - "resources/views/split-fiscal/**"
  - "resources/views/public/split-fiscal.blade.php"
  - "resources/views/components/split-fiscal/**"
  - "resources/css/components/split-fiscal.css"
  - "resources/js/modules/cooldown.js"
  - "resources/js/modules/slot-link.js"
  - "tests/Feature/SplitFiscalDashboardTest.php"
  - "tests/Feature/DigibeeBoardCompleteSyncTest.php"
---

### "Monitoramento Digibee": one board, several processes

Since 2026-12-10 the module serves more than Split Fiscal. `App\Enums\DigibeeBoard`
lists the boards — `split-fiscal` and `svl-erp` (SVL ⇄ ERP: the sales-order RFCs
`zfl-cria-ordem-vendas`, `zcav-cria-ordem-vendas`, `zfl-muda-status-ordem`,
`zfl-cancela-ordem-vendas`) and, since 2026-12-11, `vtex` (E-Commerce / VTEX:
every `vtex-2026` pipeline plus `api-integra-estoque-preco`) — and everything
below applies to each. The classes,
tables and the old command names keep "Split Fiscal" because it came first;
don't rename them for the sake of it (old migrations call
`split-fiscal:rederive`, which is now an alias).

- **A board is a config file** (`DigibeeBoard::configFile()`): title, texts,
  systems, processes, `reader`, what is never stored, look-back, pages,
  retention. A new board is a new case + a new file, not a new module.
- **Routes are one group per board**, `/{board}/…` named `{board}.*`, whose
  `board` DEFAULT tells the shared controller which (`DigibeeBoard::current()`).
  Only Split Fiscal has a magic link (`publicLinkSubject()`); SVL ⇄ ERP's
  payloads are customers' orders and stay inside Leo.
- **A pipeline belongs to one board**, so executions carry no `board` column —
  `forBoard()` is the board's pipeline list, and the payload dialog 404s an
  execution of another board's pipeline (ids are sequential). Syncs DO carry
  `board`: each board has its own window, lock (`{board}:sync`), cooldown
  (`{board}:refresh-cooldown`), freshness line and poll version.
- **`reader` says how payloads speak.** `promob` is the Split Fiscal contract
  (`ExecutionOutcome`, below). `sap-rfc` (`SapRfcReading`) reads SOAP
  envelopes: a refusal is an HTTP **200** with `E_RESULTADO` `NOK`, `E_ERROR`
  and `E_T_MATNR_ERRO`, so the code alone would paint it green; an answer that
  is not an envelope falls back to `ExecutionOutcome`. Reference templates read
  ONE map, request fields first, then the answer's (`E_VBELN` is only answered).
  `""` is how an empty order number comes back and counts as empty.
- **Which ERP answered is worked out from the store** (`destinations` in the
  board's config; `SplitFiscalFlows::destinationOf()`): the request's
  `PARTNER_ID` below 2000 is a Leo store on the SAP, from 2000 on a partner
  store on Viasoft Construshow (the user's rule, 2026-12-10). The answer cannot
  tell — the Viasoft one is converted to the same envelope. Stored per
  execution (`destination`), it puts the real mark in the feed and the dialog,
  splits the "ERP" block and each card ("Destino"), and is a feed filter. The
  lanes and the systems strip keep the generic "ERP".
- **The VTEX board reads each pipeline's own answer** (`reader` `vtex`,
  `VtexReading`): none of them answers a `success` boolean. A batch's counters
  (`total`/`success`/`failed`, at the top or under `resumo`) decide and become
  the detail ("15 de 15 itens processados"); VTEX's `updateCount` ≥ 1 is a
  success; a step's `ok_codes` are answers, not failures (the BigQuery lookup's
  404 "Cliente não localizado"); a step's `accepted_when` matches a webhook's
  acknowledgement on `message`/`mensagem`. Anything else falls back to
  `ExecutionOutcome`, and an answer nothing reads stays `Unknown`.
- **A board may declare TABLES** (`tables` in its config,
  `App\Support\SplitFiscal\BoardTable`): one pipeline's REQUEST fields as
  columns (dot paths into the stored, already redacted request, read at the top
  or under a REST trigger's `body`), one execution per row, at
  `/{board}/tables/{key}` and its CSV at `…/csv`. Since 2026-12-11 the VTEX
  board has one, "Atualizações de preço" (`evt-send-preco-vtex`, the per-SKU
  call `api-integra-estoque-preco` fans out). The rows are the FEED's query
  (`SplitFiscalBoard::executions()`, every filter) narrowed to the pipeline: on
  the board the table's button submits the feed's form to the table
  (`formaction`), and the table page carries the same form. The CSV is every
  row those filters select, walked by id (`lazyByIdDesc`, up to Excel's 1,048,575 rows),
  semicolon-separated with a BOM like the catalog's export; a `decimal` column
  turns the SAP's "5.900" into "5,900" on screen and in the file, since Excel in
  PT-BR reads the point as thousands. Decisions behind it (2026-12-11), each
  easy to undo by accident:
  - **The user asked for "api-integra-estoque-preco", but the shape they gave
    (`SKU`, `partnerId`, `price`, `totalCost`, `_delta`) is
    `evt-send-preco-vtex`'s request.** The batch's own request is a
    `stockList` of SKU, store, quantity, price, warehouse — checked in
    production. Don't "fix" the table's pipeline back to the batch.
  - **Column labels are the field names verbatim** ("each field as a
    column"), with Data/hora and Situação added before them; on screen the
    payload button closes each row.
  - **Values are trimmed** (`totalCost` arrives as "0.000 "), and only a
    `decimal` column whose value is exactly `-?\d+\.\d+` is rewritten — an id
    with a point stays as sent.
  - **The process filter is NOT ignored**: a process without the table's
    pipeline gives an empty table, and the empty state says why. The table is
    "the feed's filters", not a filter set of its own.
  - **The CSV is unpaged on purpose**: it is the export of the filtered set,
    not of the screen. It walks by id, newest first, which is near enough to
    `executed_at` and never repeats a row the sync inserts meanwhile.
  - **A new table is configuration**: another `tables` entry (pipeline, title,
    description, columns). The routes exist on every board and 404 a key its
    config does not declare.
- **A system off the strip** (`extra_systems`, the VTEX board's BigQuery) is
  named and drawn, but has no block on the systems strip and is not counted
  there. A lane joins its step's OWN two systems: the strip's left one on the
  left, and a step sending from the right (or to the left) runs backwards —
  VTEX → BigQuery is drawn BigQuery ← Digibee ← VTEX.
- **VTEX volume:** stock runs ~1,200 times a MINUTE and price ~1,550 (~3.9
  million a day together; Digibee's own totals, 2026-12-17 — the "~200
  thousand a day" this file said was what the truncated sync stored). So the
  board reads with a two-minute overlap and 150 pages a pipeline (~190 pages,
  ~2 min a run), keeps stock's and price's SINGLE executions 24 hours
  (`detail_retention_hours`) and their counts, like everything else, 3 days;
  first looks back 1 h. Its "Últimos 7 dias" shows those 3 days. Under the feed
  and the price table, a period longer than 24 h says so (`detail_note`,
  `SplitFiscalBoard::detailNote()`). The price table's CSV stops at Excel's
  1,048,575 rows (`BoardTable::CSV_MAX_ROWS`) — a day of price is ~2 million.
- **What SVL ⇄ ERP never stores:** the delivery address (`omit_xml_elements`,
  `I_ZFLTB010` → `[omitido]`), the HTTP `headers`, and the order tables the
  answer echoes (`drop_response_xml_elements`). XML is stored without the
  indentation the SAP.Api pads it with; `SplitFiscalDisplay::payload()` lifts it
  out of the JSON and indents it again. That matters at ~40 thousand executions
  a day (`zfl-muda-status-ordem` alone is ~30 thousand), which is also why its
  retention is 7 days and its first look-back 24 h.
- **The MCP reads them too** (since 2026-12-10): `get_digibee_board` (the
  board's summary and feed, the screen's filters, `SplitFiscalBoard::executions()`
  — the feed's own query) and `get_digibee_board_execution` (one execution's
  stored payloads, by `execution_key`, refused on another board). From the local
  copy only, so they cost no Digibee session and have no module (`module()`
  null), like the screens that open to every account. The live log tools stay
  Integrations'.
- **The rail groups them**: one "Monitoramento Digibee" icon whose hover (or
  focus) flyout lists the boards (`x-layouts.rail-group`, an item with
  `children` in the layout's `$sections`); the drawer lists them indented.

### The Split Fiscal dashboard — a local copy, read by people who never open a log

`/split-fiscal` (any account, through Entra like `/docs`) and its magic link
`/public-split-fiscal/{token}` show the five Split Fiscal pipelines as SAP ⇄
Digibee ⇄ PromobERP lanes, totals, an activity chart and a feed whose rows open
the stored request and response. The spec is
`ppr/progress/done/split-fiscal-dashboard.md`; what follows is what the code
assumes and is easy to undo.

- **Nothing on the screen reads Digibee.** Every view, poll and payload dialog
  reads `split_fiscal_executions`. Only `SyncSplitFiscalExecutions` reaches
  the platform: from the schedule (`digibee-board:sync {board}`, every five minutes) and
  from "Atualizar agora". A magic-link visitor must never be able to spend the
  server's Digibee session ("Sessão Digibee") by loading a page.
- **Payloads are redacted BEFORE they are stored** (`LogRedactor::json()` per
  string, then the whole). Credentials on every board; personal data (CPF/CNPJ,
  e-mail, phone) only on a SHAREABLE board (`DigibeeBoard::shareable()`), since
  the magic link serves what is stored and an unredacted row would be an
  unredacted public page. SVL ⇄ ERP and VTEX, Leo accounts only, keep personal
  data since 2026-12-16 — the owner chose "Logs + SVL/VTEX" when log reads
  stopped masking it (`ppr/rules/digibee-knowledge-base.md`). Giving a board a
  magic link therefore turns its masking on for NEW rows only: run
  `digibee-board:rederive {board}` over the stored ones before the link goes
  out. Don't
  add a column that keeps the raw payload "for debugging".
- **The window moves only on success.** A run starts at the last SUCCESSFUL
  run's `window_to` minus `overlap_minutes`, and the upsert on `execution_key`
  makes the overlap free. A failed run (no session, a 5xx) records its error and
  moves nothing, so the next one re-asks the same window. It never reaches back
  past `retention_days`, which is what Digibee itself keeps.
- **A read never skips** (2026-12-17, `ppr/progress/done/digibee-board-complete-sync.md`).
  Pages come OLDEST first (`order: ascending`, accepted by the route though the
  web app never asks it), up to the board's `max_pages` a pipeline. A pipeline
  with pages left stops at the last execution it read; the run's `window_to`
  becomes the earliest such instant and `truncated` is set, so the next run
  carries on from there, and the board shows "A leitura está atrasada" with
  that instant. Until then pages came newest first and the sync went through
  `ExecutionCollector::paged()`, which clamps every page count to 20 (it is the
  LOG SEARCH's limit): VTEX's 60 and SVL's 40 were silently 20, and VTEX lost
  two minutes in every five for weeks, with `truncated` written and never
  shown. Don't route the sync back through `paged()`. Pages are stored as they
  arrive (150 pages of payloads do not fit in memory together); the lock lasts
  600 s.
- **The ten-second cooldown is GLOBAL** (`RefreshSplitFiscalBoard`,
  `Cache::add`), not per person: it protects the one Digibee account every
  reader shares, and a magic-link press counts against the internal screen's
  too. The `split-fiscal-refresh` limiter in front of it is per client and only
  stops one browser hammering a button that is answering "aguarde". The
  schedule and the button also share `Cache::lock('split-fiscal:sync')`, so a
  press during a scheduled run answers "já está em andamento" instead of
  reading the window twice.
- **The browser mirrors the cooldown, it does not decide it.** The board renders
  the button with `data-ak-cooldown-until` (epoch ms, from the cache) and
  `cooldown.js` disables it and counts down in `data-ak-cooldown-label`. A press
  swaps the board, so the new button carries the new instant.
- **Three slots, top to bottom, and the filter form between the first two.**
  `Board` (freshness, the three systems with the animated lanes, the four big
  numbers), then the GET filter form, then `Feed`, then `Processes` (the cards
  and the activity chart) — the order the user asked for on 2026-12-02: the
  executions are what people come for, the cards explain them. The refresh and
  the poll swap all three; the form sits outside every slot, so a poll landing
  mid-typing keeps the text. The poll URL carries `v` = the newest FINISHED sync
  id; the endpoint answers `[]` (one `max(id)`, no render) until a newer one
  exists, and the swapped marker carries the new `v`, which stops the old loop.
- **A page of the feed is the feed alone** (2026-12-16, `ppr/progress/done/digibee-board-paging.md`).
  Paging used to cost ~4 s on VTEX's three days, all of it re-drawing the
  cards and the chart, which a page never changes. Three things keep it cheap,
  each easy to undo:
  - the page links carry `data-ak-slot-link` (`slot-link.js`): the board's own
    URL fetched as JSON, where `index`/`show` answer only the `Feed` slot
    (`SplitFiscalController::feedPage`); the same URL in a tab is the whole
    board. The poll still swaps the feed back to its first page, as it did;
  - pages are by CURSOR (`SplitFiscalBoard::paged()`, the feed and the
    tables): constant at any depth, and a row the sync inserts meanwhile does
    not shift the next page. `paged()` adds the cursor's `executed_at` as a
    plain bound, because Laravel's own `a < ? or (a = ? and id < ?)` is an OR
    no index starts from — without it a deep page walked every newer row.
    A cursor `paged()` did not write (anything but `executed_at` as a real
    `Y-m-d H:i:s`, a positive integer `id` and a boolean direction) is
    ignored and the first page shown: Laravel decodes any base64 JSON, and a
    hand-made one was a 500 for anyone holding the magic link (fixed
    2026-12-16, `ppr/progress/done/digibee-board-paging-hardening.md`). Rows
    sharing a second are the common case on VTEX; `id` orders them. Where
    "Página N" was, the bar prints the page's time span
    (`SplitFiscalDisplay::span()`), since a cursor has no page number; while a
    page loads the feed is `aria-busy` and dimmed;
  - the cards and the "Atividade" chart never read the executions: they sum
    the five-minute ROLLUP (below), one row per bucket and outcome.
- **The numbers come from a rollup** (2026-12-17): `split_fiscal_rollups`
  (pipeline, five-minute bucket, outcome, destination; executions, elapsed sum
  and count) and `split_fiscal_error_rollups` (the same errors by
  `ExecutionOutcome::family()`; a row there is already counted in the first
  table, which is why they are two). `RollUpSplitFiscalExecutions`, after every
  read, DELETES the buckets the window touched and counts them again from the
  executions — never increments: the overlap, a late execution and a re-read
  all land in the same bucket. Things easy to break:
  - **never below the oldest execution still stored** for a pipeline, and that
    bucket itself only when it is inside the pipeline's retention: a bucket
    whose executions were pruned is all count, and a recount would zero it.
    Read from what is stored, not from the retention, so the first count (the
    migration, `digibee-board:rollup`) took the days stored before stock and
    price kept 24 hours;
  - a period starts on a five-minute mark (`SplitFiscalBoard`'s constructor),
    so the counts and the feed cover the same executions;
  - the recount reads the executions through the index `(pipeline,
    executed_at, outcome, elapsed_ms, destination)`, never the payload heap;
    only errors with a message read the heap, for `detail`. A new aggregate
    is a new rollup column, counted there;
  - the epoch is `date_part` on Postgres (`SplitFiscalRollup::bucketIndex()`),
    not `extract`, which is `numeric` since PG 14 and ~1.6× slower;
  - `rederive` recounts the board after it changes rows; tests that seed
    executions and assert numbers call `RollUpSplitFiscalExecutions` first;
  - the price table's count is the rollup's (`countFromRollup()`, from where
    the pipeline's executions are still kept) unless a search is set — counting
    ~2 million rows on every page is what it replaced.
- **Executions and counts are pruned HOURLY** (`routes/console.php`): at the
  daily 04:30, "24 hours" held up to 48. Executions by
  `DigibeeBoard::detailRetentionHours()` (a pipeline's
  `detail_retention_hours`, else `retention_days`), counts by `retention_days`.
- **Every way out of the filters lands back on them** (`#ultimas-execucoes`):
  the form's action (a GET form keeps its action's fragment), "Limpar filtros"
  and the feed's pages (`->fragment()`). Without it a filtered page reloads at
  the top, above the systems and the numbers.
- **The payload dialog is the board's own `<dialog id="split-fiscal-modal">`**,
  outside the slots (a swap would close it), opened by `modal.js`'s
  `data-ak-modal-open`. The magic link's shell has no `#main-modal`.
- **The process map is configuration** (`config/split_fiscal.php`): processes,
  steps, each step's `kind` (`ida`/`retorno`), `from`/`to`, its reference
  templates, and `omit_payload_keys`. Validated against the project's API
  document (spec §9): every `ida` is SAP (CPI) → Promob ERP, every `-retorno`
  the way back, and RF04 (baixa) has no return. Lanes draw the FIRST configured
  system on the left and the LAST on the right; a step whose sender is the right
  one runs backwards (`.sf-lane--back`). Fix a flow there, never in a view.
- **An `ida` success is a queueing ACK, not a posting.** The ERP answers
  `{"success": true}` once the document is QUEUED; the posting result comes
  back through the `-retorno` pipeline (RF05). That is why an `ida` counts
  "Aceitas", not "Sucesso", and why a `retorno` with no execution shows an
  amber notice instead of zeros: in production neither return ran between
  22/11 and 02/12/2026, which is the finding the board exists to show.
- **Outcome is never guessed green** (`ExecutionOutcome`). A `code` decides
  when there is one; otherwise the contract's shapes: the ACK's `success`, the
  ERP's business-rule LIST (`[{"type": "Error", …}]`), a wrapped `body`. A
  `retorno` is also decided by its REQUEST (RF05's `success`), since delivering
  a failed result to SAP is not a success. Anything else is `Unknown`.
- **`detail` is the main message, success or not, joined with its CAUSE** —
  the answer's `message` ("Payments processed successfully", "Erro na
  atualização do pedido"), then after an em dash what says WHY: the ACK's
  `details`, or the pipeline's `error` block, whose `body` is the ERP's list
  (production's shape: `{"message": …, "error": {"code": 400, "body":
  [{"type": "Error", "message": "Geral: Nota fiscal já importada! …"}]}}`).
  The generic message alone was the first production complaint. Also the
  business-rule list's messages, or a return's RF05 `message`; cleaned of
  "Severity: Error". `code()` reads `error.code` too. The feed shows it under every row, coloured by outcome.
  The cards group the ERRORS by `ExecutionOutcome::family()` — long numbers
  folded to "…" — because "Error processing incoming invoice <key>." is one
  error, not one per note. A column, not a read of the payload, because the
  feed's search matches it.
- **`xml` is never stored** (`omit_payload_keys`): the NF-e carries a recipient's
  CPF and address as bare digits the redactor cannot recognise, the NFS-e is
  Base64, and the magic link serves what is stored. The payload is opened, the
  key omitted and the rest redacted BEFORE outcome, detail and reference are
  read, so all three come from exactly what the database holds.
- **A rule that changes has to reach the rows already stored.** The sync
  re-reads only the last few minutes, so rows keep whatever the rules were when
  they were written — after the first fix reached production, the rows the
  first version stored still showed a bare "6218", no message, and the NF-e
  XML. `ExecutionReading` is the ONE derivation (payloads opened, `xml`
  omitted, redacted; code, outcome, message, reference), used by the sync and
  by `split-fiscal:rederive`, which applies it to what is stored (no Digibee
  session needed, idempotent). When you change a rule in `ExecutionOutcome`,
  `ExecutionReading` or the config's templates, add a migration that calls
  `split-fiscal:rederive`, like `2026_12_02_121320_rederive_split_fiscal_executions`.
- **Never assume the wrapper's key names.** The first message rules looked
  under `body`/`data`/`response`/`error` only, and the production answer had
  the ERP's list under a different key. `verdict()` and `message()` walk every
  nested structure (usual names first), and `code()` reads `code`,
  `statusCode`, `status`… at the top of the response.
- **The internal page's hero turns its overflow back on** (`!overflow-visible`)
  so the "Compartilhar" popover can hang below it; `x-ui.hero-panel`'s seam
  rounds itself (`rounded-t-[inherit]`) for exactly that case.
- **The SAP gradient id is per instance** (`x-split-fiscal.logo`): the mark is
  drawn dozens of times on one page, and a shared id defined inside a hidden
  copy leaves the others unpainted in some browsers.
