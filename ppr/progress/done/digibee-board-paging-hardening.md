# Hardening the Digibee boards' cursor pages

> **Shipped 2026-12-16. Historical document.** It records the intent and
> the decisions, and is not kept in sync with the code. What the app does
> today is in `ppr/rules/split-fiscal-dashboard.md`.

Status: **done** · revision 2 · 2026-12-16 · next: nothing — the owner deploys · history in §9

The review of `ppr/progress/done/digibee-board-paging.md`, after its deploy,
found one bug and three weak spots in the cursor pages it introduced. The
owner asked for these four to be fixed ("Sim, corrija", 2026-12-16).

---

## 1. Where we start

- `SplitFiscalBoard::paged()` takes the request's `cursor` as Laravel decodes
  it (`Cursor::fromEncoded`: any base64 JSON with `_pointsToNextItems`). A
  cursor without `id` throws `UnexpectedValueException`; an `executed_at` that
  is not a date fails the query on Postgres. Both are a 500, reachable by
  anyone on Split Fiscal's magic link. `?page=abc` used to be page 1.
- The feed test (`SplitFiscalDashboardTest`, "pages the feed by cursor")
  spaces every row a minute apart; VTEX writes ~2 executions a second, so
  rows sharing `executed_at` are the common case and untested.
- `slot-link.js` shows nothing while a page loads.
- The feed and the table lost "Página N" (a cursor has no number) and say
  nothing in its place.

## 2. Decisions

1. **A cursor that is not one of ours is ignored**, and the first page is
   shown — what `?page=abc` did. Ours is exactly `executed_at`
   (`Y-m-d H:i:s`), a positive integer `id` and a boolean direction.
2. **The slot a link lives in is marked busy** (`aria-busy`) while its page
   loads; the view dims it. A dropped answer leaves the newer click's mark.
3. **The page says the time span it holds** where "Página N" was: the oldest
   and newest execution on it, in the display timezone.

## 3. Design

- `SplitFiscalBoard::paged()`: validate, or page from the start.
- `slot-link.js`: `aria-busy` on `link.closest('[id]')` (the slot).
- `SplitFiscalDisplay::span()`: "16/12 14:31:40 – 14:32:10" (the date once
  when both share it); feed and table pagination bars.

## 4. Tests

- Malformed cursors (no id, a non-date, a non-boolean direction, not JSON)
  answer the first page, 200.
- Thirty executions in one second page without a gap or a repeat.
- The span is printed in the pagination bar.

## 5. Delivery

| phase | content | done when |
|---|---|---|
| 1 (shipped) | the four fixes | suite green, pushed |

## 6. Docs to update with the code

`ppr/rules/split-fiscal-dashboard.md` (the paging bullet).

## 7. Out of scope

From the same review, left for later: the reference search scans the whole
period (an index would be Postgres-only, `pg_trgm`); the poll pulling the feed
back to its first page (as before the cursor change); scroll position on
Back.

## 8. Open questions

none

## 9. Revision history

- **r2, 2026-12-16.** Shipped. Carbon's `canBeCreatedFromFormat()` accepted
  30/02 (PHP rolls it into March, Postgres refuses it), so the cursor's date
  is checked by a round trip instead.
- **r1, 2026-12-16.** First draft, from the post-deploy review.
