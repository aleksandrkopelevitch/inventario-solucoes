---
paths:
  - "config/split_fiscal.php"
  - "app/Support/SplitFiscal/**"
  - "app/Actions/SplitFiscal/**"
  - "app/Services/SplitFiscal/**"
  - "app/Console/Commands/SplitFiscalSyncCommand.php"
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
- **Two slots, and the filter form between them.** `Board` (top) and `Feed`
  (list) are swapped together by the refresh and the poll; the GET filter form
  sits outside both, so a poll landing mid-typing keeps the text. The poll URL
  carries `v` = the newest FINISHED sync id; the endpoint answers `[]` (one
  `max(id)`, no render) until a newer one exists, and the swapped marker
  carries the new `v`, which is what stops the old loop.
- **The payload dialog is the board's own `<dialog id="split-fiscal-modal">`**,
  outside the slots (a swap would close it), opened by `modal.js`'s
  `data-ak-modal-open`. The magic link's shell has no `#main-modal`.
- **The process map is configuration** (`config/split_fiscal.php`): processes,
  steps, and each step's `from`/`to`. Lanes draw the FIRST configured system on
  the left and the LAST on the right, and a step whose sender is the right one
  runs backwards (`.sf-lane--back`). The directions were not verified against
  production when this shipped (spec §9) — fix them there, never in a view.
- **Outcome is never guessed green.** `ExecutionOutcome`: a `code` decides
  when there is one; otherwise an explicit failure/success marker in the
  answer; otherwise `Unknown` ("Sem confirmação", amber).
- **The SAP gradient id is per instance** (`x-split-fiscal.logo`): the mark is
  drawn dozens of times on one page, and a shared id defined inside a hidden
  copy leaves the others unpainted in some browsers.
