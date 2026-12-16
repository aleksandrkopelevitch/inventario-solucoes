# The PPR sync as a script inside maintain-ppr

> **Shipped 2026-12-16. Historical document.** It records the intent and the
> decisions, and is not kept in sync with the code. What applies today is in
> `ppr/processes/maintain-ppr/SKILL.md` ("After any change").

Status: **done** · revision 1 · 2026-12-16 · history in §9

The ppr tool stops being an npm package: it becomes two skills, and its sync
and check a dependency-free script inside `maintain-ppr`
(`scripts/ppr.mjs`), for the agents this repository uses: Claude Code, Codex,
Gemini CLI and Antigravity. This repository moves to it.

---

## 1. Where we start

- `ppr/config.json` pins `npx --yes @alekop/ppr@0.6.0`, with Antigravity as
  the one rule target and three links.
- `tests/Unit/PprStructureTest.php` reads that command (or `PPR_BIN`) and runs
  its `check`.
- `ppr/processes/maintain-ppr/SKILL.md` names the npm command and the tool's
  `SPEC.md`; there is no `.gemini/settings.json`.

## 2. Decisions

1. The tool is a skill, not a package; `@alekop/ppr` is deprecated on npm
   (owner, 2026-12-16: "Vamos descontinuar, porque não faz sentido").
2. The agents are Claude Code, Codex and Gemini/Antigravity (owner,
   2026-12-16: "Vou focar somente em Gemini/Antigravity, Claude e Codex").
3. This repository's `maintain-ppr` and `write-spec` keep their own text;
   only the command, the agents table and the `SPEC.md` pointer change.

## 3. The change

`ppr/config.json` goes; `scripts/ppr.mjs` joins `maintain-ppr`, whose "After
any change" names it; `PprStructureTest` runs it; `.gemini/settings.json`
points Gemini CLI at `AGENTS.md`, which says Gemini, like Codex, follows the
map.

## 4. Tests

`composer test`, `PprStructureTest` included. The script was checked against
the 0.6.0 tool on its conformance projects: the same generated files.

## 5. Delivery

| phase | content | done when |
|---|---|---|
| 1 | the files above and this spec (done) | merged and pushed |

## 6. Docs to update with the code

none beyond §3

## 7. Out of scope

The generated files themselves: the script writes them byte for byte as 0.6.0
did, so the sync changes none.

## 8. Open questions

none

## 9. Revision history

- **r1, 2026-12-16.** First draft, shipped in the same commit.
