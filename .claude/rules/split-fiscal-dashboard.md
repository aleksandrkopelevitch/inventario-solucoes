---
paths:
  - "config/split_fiscal.php"
  - "app/Support/SplitFiscal/**"
  - "app/Actions/SplitFiscal/**"
  - "app/Services/SplitFiscal/**"
  - "app/Console/Commands/SplitFiscalSyncCommand.php"
  - "app/Console/Commands/SplitFiscalRederiveCommand.php"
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
  - "tests/Feature/SplitFiscalDashboardTest.php"
---

### The Split Fiscal dashboard — a local copy, read by people who never open a log

`/split-fiscal` (any account, through Entra like `/docs`) and its magic link
`/public-split-fiscal/{token}` show the five Split Fiscal pipelines as SAP ⇄
Digibee ⇄ PromobERP lanes, totals, an activity chart and a feed whose rows open
the stored request and response. The spec is
`docs-and-specs/split-fiscal-dashboard.md`; what follows is what the code
assumes and is easy to undo.

- **Nothing on the screen reads Digibee.** Every view, poll and payload dialog
  reads `split_fiscal_executions`. Only `SyncSplitFiscalExecutions` reaches
  the platform: from the schedule (`split-fiscal:sync`, every five minutes) and
  from "Atualizar agora". A magic-link visitor must never be able to spend the
  server's Digibee session ("Sessão Digibee") by loading a page.
- **Payloads are redacted BEFORE they are stored** (`LogRedactor::json()` per
  string, then the whole). The magic link serves them, so an unredacted row
  would be an unredacted public page. Don't add a column that keeps the raw
  payload "for debugging".
- **The window moves only on success.** A run starts at the last SUCCESSFUL
  run's `window_to` minus `overlap_minutes`, and the upsert on `execution_key`
  makes the overlap free. A failed run (no session, a 5xx) records its error and
  moves nothing, so the next one re-asks the same window. It never reaches back
  past `retention_days`, which is what Digibee itself keeps.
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
