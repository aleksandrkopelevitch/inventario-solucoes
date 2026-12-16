# Move to ppr 0.6.0: a spec before any change

> **Shipped 2026-12-16. Historical document.** It records the intent and the
> decisions, and is not kept in sync with the code. What applies today is in
> `AGENTS.md` ("A spec before any change") and
> `ppr/processes/write-spec/SKILL.md`.

Status: **done** · revision 1 · 2026-12-16 · history in §9

ppr 0.6.0 has every agent find or open a spec in `ppr/progress/` before any
change, however small, so an agent arriving with no session behind it can
tell where the work stands. This repository moves to it.

---

## 1. Where we start

- `ppr/config.json` pins `@alekop/ppr@0.5.0`.
- `AGENTS.md` says to read a spec only "when someone asks about that work";
  its table's "read when" for Progress is "someone asks to work on it".
- `ppr/processes/write-spec/SKILL.md`, adapted here from the 0.5 template
  (English names, `finish-spec`, the `git-flow` step), says "a single fix
  needs none".

## 2. Decisions

1. Always a spec, however small (owner, 2026-12-16: "Precisamos sempre criar
   uma spec, mesmo que seja pequena, principalmente para que um agente que
   não tenha contexto de sessão, olhe e/ou crie uma spec para saber o
   progresso").
2. `write-spec` takes the 0.6 text by hand, keeping this repository's own
   lines; `init` never overwrites an existing file.

## 3. The change

`AGENTS.md` gains the paragraph "A spec before any change" and the new
"read when"; `write-spec` drops the exemption, gains step 0 (look for an
existing spec first), keeps the Status true as each phase starts and ends,
and finishes a one-change spec in that same commit; the command moves to
0.6.0.

## 4. Tests

`composer test`, `PprStructureTest` included: the sync with 0.6.0 leaves the
generated files in sync.

## 5. Delivery

| phase | content | done when |
|---|---|---|
| 1 | the three files above and this spec (done) | merged and pushed |

## 6. Docs to update with the code

none beyond §3

## 7. Out of scope

`git-flow` and `finish-spec` already fit: the first updates a spec's Status
before committing, the second archives it.

## 8. Open questions

none

## 9. Revision history

- **r1, 2026-12-16.** First draft, shipped in the same commit.
