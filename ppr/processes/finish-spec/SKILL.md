---
name: finish-spec
description: "Closing a spec whose every phase has shipped: move it to ppr/progress/done/ with a historical banner and rewrite what points at it. Use at the end of a spec's last phase, or when asked to archive a spec."
---

# Finish a spec

A spec in `ppr/progress/` is done when every phase has shipped AND nothing in
its open-questions section is still open (`mcp-write-tools.md` §14 kept that
one out of `done/` for a month after its phases shipped, until its shrink
calibration ran in production). Propose the move as part of
the wrap-up of the last phase; it ships with the `git-flow` process.

1. `git mv` the file to `ppr/progress/done/` — a folder, never a `-done`
   filename suffix. Listing `ppr/progress/` then shows only active work, and a
   finished spec is not read by accident.
2. Add this banner right under the title, naming where the current behaviour
   lives:

   > **Shipped YYYY-MM-DD. Historical document.** It records the intent and
   > the decisions, and is not kept in sync with the code. What the app does
   > today is in `ppr/rules/<rule>.md` and the README section "<section>".

3. Rewrite every reference to the old path (docblocks, rules, other specs,
   README) — 30+ files cite specs by section. Leave references inside
   migrations that already ran in production alone.
4. Run the sync (`maintain-ppr`), so the map's "Open work" list drops the spec.

Deleting a finished spec instead was considered and rejected on 2026-11-29:
it would break every citation, and the banner already covers the one real cost
of keeping it — an archived spec drifts from the code.
