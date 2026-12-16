# Paging the Monitoramento Digibee boards without re-reading the whole period

> **Shipped 2026-12-16. Historical document.** It records the intent and
> the decisions, and is not kept in sync with the code. What the app does
> today is in `ppr/rules/split-fiscal-dashboard.md`.

Status: **done** · revision 2 · 2026-12-16 · next: nothing — the owner deploys (the migration builds one index on `split_fiscal_executions`) · history in §9

The owner reported that paging "Últimas execuções" on the Split Fiscal, SVL ⇄
ERP and VTEX boards is very heavy. Measured on a local Postgres holding a
production-sized copy, every "Mais antigas" click spent ~4 s on the VTEX board
(3 days) re-drawing the activity chart, not on the feed. This makes a page of
the feed cost what a page of the feed costs.

---

## 1. Where we start

- The feed's links are full-page GETs of `/{board}?page=N`
  (`components/split-fiscal/feed.blade.php`), so every page re-renders the
  three slots: `Board` (totals, systems), `Feed`, `Processes` (cards and the
  "Atividade" chart) — `SplitFiscalController::index`.
- `SplitFiscalBoard::activity()` streams every execution of the period
  (`executed_at`, `outcome`) into PHP and buckets it there with Carbon:
  ~600 thousand rows on VTEX's 3 days.
- `SplitFiscalBoard::feed()` and the table page (`SplitFiscalController::table`)
  use `simplePaginate`: an OFFSET that grows with the page.
- Indexes on `split_fiscal_executions`: `(pipeline, executed_at)`,
  `executed_at`, `reference`, `execution_key` unique. The aggregates
  (`stepStats`, `activity`) read `outcome`, `elapsed_ms` and `destination` from
  the heap: a sequential scan of ~1.7 GB on the benchmark.

Benchmark (Postgres 15, 600k VTEX + 280k SVL + 10k Split Fiscal rows, payloads
~1.6 KB), per render:

| piece | VTEX 24h | VTEX 3d | SVL 7d |
|---|---|---|---|
| `activity()` | 1.16 s | 3.46 s | 1.78 s |
| `stepStats()` | — | 0.36 s | 0.41 s |
| feed page 1 / 500 / 5000 | 3 / 27 / 95 ms | 1 / 30 / 100 ms | 2 / 55 / 298 ms |

## 2. Decisions

1. **A feed page swaps only the feed.** The board's index answers JSON
   (`wantsJson()`) with the `Feed` slot alone; the links stay real URLs, so a
   new tab, a reload or no JS still gets the whole page. The URL is pushed into
   history and Back redraws the page it names.
2. **Keyset pages** (`cursorPaginate` over `executed_at desc, id desc`) for the
   feed and the table: constant cost at any depth, and a row the sync inserts
   meanwhile never shifts the next page. The "Página N" label goes: a cursor has
   no page number.
3. **The chart is aggregated in SQL**, one row per bucket and outcome. The
   bucket arithmetic is the one PHP did (seconds since the first bucket,
   divided by the bucket's length), so the chart is identical; only the epoch
   expression is per driver (Postgres in production, SQLite in tests and dev).
4. **One covering index** `(pipeline, executed_at, outcome, elapsed_ms,
   destination)` replaces `(pipeline, executed_at)`, its prefix: the cards and
   the chart become index-only scans instead of reading every payload page.

## 3. Design

- `SplitFiscalBoard::feed()` → `CursorPaginator`; `activity()` grouped in SQL.
- `SplitFiscalController::index` and `PublicSplitFiscalController::show`:
  `wantsJson()` → `{updatableSlots: [Feed]}`.
- `resources/js/modules/slot-link.js`, hook `data-ak-slot-link`: a link whose
  page is fetched as JSON and whose slots are swapped in place.
- Migration replacing the index.

## 4. Tests

- The chart's buckets keep their counts (existing board tests, plus one that
  checks a bucket's counts).
- The feed pages by cursor: the second page holds the next rows, a JSON request
  answers only the feed slot, on both surfaces.
- The table pages by cursor.

## 5. Delivery

| phase | content | done when |
|---|---|---|
| 1 (shipped) | SQL chart, keyset pages, feed-only swap, covering index | suite green, pushed |

## 6. Docs to update with the code

`ppr/rules/split-fiscal-dashboard.md` (paging and the chart),
`ppr/rules/data-ak-attribute-reference.md` (the new hook's module).

## 7. Out of scope

- The MCP's `get_digibee_board` keeps `offset`: it is its published contract,
  capped per call, and costs ~100–300 ms at its deepest.
- Caching the cards between syncs: with the index they cost ~0.2 s and run on
  a full load and on a poll, not on a page.

## 8. Open questions

none

## 9. Revision history

- **r2, 2026-12-16.** Shipped. The keyset page needed one more step: Laravel's
  cursor clause is an OR, so `paged()` adds the cursor's `executed_at` as an
  indexable bound (deep pages 50–270 ms → ~2 ms). After the change, on the
  same data: chart 1.2–3.6 s → 13–180 ms, cards 0.35–0.46 s → 0.03–0.26 s,
  a page of the feed ~2 ms at any depth, rendered alone. The SQL chart was
  checked bucket for bucket against the old PHP one on all three boards and
  periods.
- **r1, 2026-12-16.** First draft, with the benchmark that located the cost.
