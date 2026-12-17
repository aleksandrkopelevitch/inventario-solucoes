# Every VTEX execution on the board, counted from a rollup

> **Shipped 2026-12-17. Historical document.** It records the intent and
> the decisions, and is not kept in sync with the code. What the app does
> today is in `ppr/rules/split-fiscal-dashboard.md` and the README section
> "E-Commerce / VTEX".

Status: **done** · revision 2 · 2026-12-17 · next: nothing — the owner deploys; after it, check in production that a VTEX run takes ~2 min and is not truncated · history in §9

The VTEX board shows a quarter to a third of the stock and price executions:
every five-minute read stops at 2,000 per pipeline and drops the rest of its
window, without saying so. The owner chose to read them all (option (a),
2026-12-17): the sync reads every execution, the cards and the chart count
from a rollup of five-minute buckets, and stock and price keep their single
executions for 24 hours while their counts stay for the board's three days.

---

## 1. Where we start

Measured in production over SSH on 2026-12-17 (read-only, plus one
`VACUUM (ANALYZE) split_fiscal_executions`):

- **Every VTEX read in 24 h was truncated** (288 of 288 `split_fiscal_syncs`,
  `truncated` true, ~4,160 fetched each). `SyncSplitFiscalExecutions` calls
  `ExecutionCollector::paged()` per pipeline, which clamps any page count to
  `ExecutionCollector::MAX_PAGES` (20 × 100) — the board's `max_pages` (VTEX
  60, SVL 40) is silently ignored. The route answers NEWEST first, so what is
  lost is the oldest part of each window: per-minute counts show two empty
  minutes in every five (`evt-send-estoque-vtex` 01:13=733 01:14=1207 01:15=60,
  01:16–01:17 none).
- **The real volume** (Digibee's own `total` per window, 2026-12-17 ~12:00
  UTC): `evt-send-estoque-vtex` 1,190/min, `evt-send-preco-vtex` 1,546/min —
  ~3.9 million a day together, against the "~200 thousand a day" in
  `config/vtex.php` and `ppr/rules/split-fiscal-dashboard.md`. The board
  stored 576,000 each (2,000 × 288). `api-integra-estoque-preco` (~16/min) was
  complete.
- **The API**: ~0.6 s a page of 100; `total` is exact under 10,000 (capped
  there); `pagination.order: "ascending"` is accepted and answers oldest
  first (probed in production; `DigibeeMonitorClient::windowed()` always sends
  `descending`).
- **Nothing on screen says a read was truncated**: `SplitFiscalSync.truncated`
  is written and never read (`resources/views/components/split-fiscal/board.blade.php`
  shows only a failed read).
- **Aggregates read the detail table**: `SplitFiscalBoard::stepStats()`
  (totals by pipeline and outcome, elapsed sum and count, destinations, error
  messages grouped and folded by `ExecutionOutcome::family()`, last
  execution) and `activity()` (the chart) scan
  `split_fiscal_executions` over the period. On VTEX's 72 h (~2.7 M rows, a
  third of reality) after the VACUUM: chart ~1.5 s (`extract(epoch …)` is
  `numeric` in PG 14+; `date_part` gives the same buckets in ~0.93 s), the
  bare index scan ~0.6 s. Four times the rows would make each render several
  seconds.
- **Server**: 2 vCPU, 3.8 GB RAM, `shared_buffers` 128 MB, 54 GB free disk.
  The table is 2.2 GB for 3.2 M rows (~700 B a row with its indexes).
- **Retention** is one number per board (`retention_days`, VTEX 3), pruned
  daily at 04:30 by `model:prune` (`routes/console.php`).
- Tests seed `split_fiscal_executions` directly and assert the board's
  numbers (`tests/Feature/SplitFiscalDashboardTest.php`,
  `SvlErpBoardTest.php`, `VtexBoardTest.php`, `DigibeeBoardMcpTest.php`).

## 2. Decisions

1. **Option (a)** — the owner, 2026-12-17: "Vamos de (a)", on the proposal
   "(a) com 24 h de detalhe para estoque e preço, e a tabela de resumo
   guardando 3 dias".
2. **The sync reads oldest first and never skips.** Each pipeline is paged
   ASCENDING from the window's start, up to the board's `max_pages` a run (no
   clamp of 20). A pipeline that still has pages left stops at the last
   execution it read, and the run's `window_to` becomes the EARLIEST such
   instant: the next run starts there (minus the overlap), so a backlog is
   caught up, never dropped. Pipelines that finished re-read the difference;
   the upsert makes that free.
3. **VTEX: `max_pages` 150, overlap 2 minutes.** A run reads ~7 minutes:
   ~8 k stock + ~11 k price ≈ 190 pages ≈ 2 min. 150 pages a pipeline is
   twice a run's arrivals, so a backlog shrinks by about one run per run. The
   ten-minute overlap of the other boards stays (their windows are small).
4. **Pages are stored as they arrive**, not collected first: 150 pages of
   payloads in memory is too much.
5. **The cards and the chart count from a rollup of five-minute buckets**
   (`split_fiscal_rollups`: pipeline, bucket, outcome, destination,
   executions, elapsed sum and count; `split_fiscal_error_rollups`: pipeline,
   bucket, error family, executions). Five minutes, not an hour: the chart's
   buckets (1, 3, 6 h) and the period's start fall on it, and it is the sync's
   own beat. A period's numbers start at the five-minute mark before its
   start — at most five minutes more than "the last 24 hours".
6. **The rollup is recomputed from the detail after every read**, for the
   buckets the window touched: deleted and counted again, so a late
   execution, the overlap and a re-read never count twice. Never below the
   oldest execution still stored for that pipeline, and that bucket only
   when it is inside the pipeline's retention (the prune may have taken part
   of it). Read from what is stored, not from the configured retention, so
   the deploy's first count takes the two days of stock and price stored
   before they kept 24 hours.
7. **Stock and price keep single executions for 24 hours**
   (`detail_retention_hours` per pipeline in the board's config); every other
   pipeline, and every rollup, keeps the board's `retention_days`. Executions
   and rollups are pruned HOURLY, or 24 h would hold up to 48 h before the
   daily prune.
8. **A lagging read is shown.** When the last successful read was truncated,
   the board says so and up to when it has everything.
9. **The feed and the price table say when single executions are kept for
   less than the period** (the board's `detail_note`, shown when the period is
   longer than the shortest `detail_retention_hours` in scope).
10. **`date_part`, not `extract`, for the epoch on Postgres** — same buckets,
    float8 instead of numeric.
11. **`rederive` rebuilds the board's rollup** after it changes rows, and a
    migration builds the rollup from what is stored when the table is
    created (`digibee-board:rollup`, also for hand use).
12. **The price table counts from the rollup** unless a search is set, and its
    CSV stops at Excel's 1,048,575 rows: a day of price is ~2 million, and
    counting or exporting them all on a click is the cost this work removes.

## 3. Design

**Client.** `DigibeeMonitorClient::executions()` takes an `$order`
(`descending` default, or `ascending`); anything else is refused.

**Sync** (`SyncSplitFiscalExecutions`). Per pipeline: page ascending from
`from` to `to`, `store()` each page, count pages; if pages remain at
`max_pages`, remember the last record's timestamp. `window_to` = the earliest
remembered instant, or `to`. `truncated` = any pipeline stopped. Then
`RollUpSplitFiscalExecutions::handle($board, $from, $to)`. Lock 600 s (a run
may take minutes now). A failed run still moves nothing.

**Rollup** (`App\Actions\SplitFiscal\RollUpSplitFiscalExecutions`). For each
board pipeline: lower bound = max(floor₅(from), the bucket of its oldest
stored execution — the next one when that bucket starts before its detail
retention); delete both rollups' rows of that pipeline in [lower, to]; then
one grouped query over the detail (pipeline, bucket, outcome, destination;
count, sum and count of elapsed — the covering index), one over errors with a
detail (bucket, detail; heap reads for errors only) folded into families in
PHP; insert. Bucket expression per driver (`date_part('epoch', …)` /
`strftime('%s', …)`), floored to 300 s. `rebuild($board)` = over the board's
whole retention.

**Board** (`SplitFiscalBoard`). `stepStats()` and `activity()` read the
rollups over [floor₅(from), to]; `last_at` still from the detail (one indexed
row per pipeline). The feed, the tables, the CSV and the MCP's executions
are unchanged (detail).

**Models.** `SplitFiscalRollup`, `SplitFiscalErrorRollup` (MassPrunable, by
the board's `retention_days`). `SplitFiscalExecution::prunable()` honours
`detail_retention_hours`. Schedule: the three pruned hourly; the daily
`model:prune` keeps the others.

**Screens** (PT-BR, verbatim):
- board, amber notice when `lastSucceeded->truncated`: "**A leitura está
  atrasada.** A Digibee tinha mais execuções do que cabem numa leitura: o
  painel já tem tudo até {d/m H:i}, e as próximas leituras buscam o resto."
- feed and table footer, when it applies: the board's `detail_note` — VTEX:
  "Estoque e preço: as execuções uma a uma ficam guardadas por 24 horas; os
  números e o gráfico cobrem o período todo."

## 4. Tests

- Sync: pages ascending (the request says `ascending`); past `max_pages` the
  run is truncated and `window_to` is the last record read; the next run
  starts there minus the overlap; no clamp at 20 pages.
- Rollup: counts per bucket, outcome, destination and error family equal the
  detail's; a second read of the same window does not double; a pipeline's
  buckets older than its detail retention are kept, not recounted empty.
- Board: totals, cards and chart come from the rollup (detail rows without a
  rollup are not counted; a rollup without detail is); the truncated notice;
  the detail note on VTEX's 3 days and not on 24 h.
- Prune: stock and price detail past 24 h go, other VTEX pipelines' stay;
  rollups past the board's retention go.
- Existing tests that seed detail and assert numbers roll up first.

## 5. Delivery

| phase | content | done when |
|---|---|---|
| 1 (coded) | client order, ascending sync, rollup tables + action + backfill migration, board reads rollups, per-pipeline detail retention, hourly prune, notices, `date_part`, config and docs | suite green, merged to main; the owner deploys |

## 6. Docs to update with the code

- `ppr/rules/split-fiscal-dashboard.md`: VTEX volume; "the window moves only
  on success" (ascending, `window_to` as coverage); the aggregates read the
  rollup (replaces the covering-index note's "a new aggregate belongs in that
  index"); per-pipeline detail retention; hourly prune.
- `config/vtex.php` comments (volume, pages, overlap).
- `GetDigibeeBoard` description: stock and price detail is 24 h.

## 7. Out of scope

- **Parallel page requests.** Cursor pages are sequential; slices in parallel
  would halve a run but double the load on one person's session. ~2 min a run
  fits the five minutes.
- **A per-pipeline window** (`window_to` per pipeline). The board's earliest
  instant costs some re-reading during a backlog and nothing otherwise.
- **The history already stored**: the three days read before this ships stay
  a third of reality until they age out.

## 8. Open questions

none

## 9. Revision history

- **r2, 2026-12-17.** Coded and shipped in one change. Two findings while
  coding: the guard below the rollup reads the oldest stored execution (the
  configured retention would have zeroed two days of stock and price on the
  deploy's first count; a check on a scratch Postgres showed it), and the
  price table's count and CSV had to follow (decision 12).
- **r1, 2026-12-17.** First draft, from the production measurements and the
  owner's choice of option (a).
