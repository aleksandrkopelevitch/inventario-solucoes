# Take the AKOP Core script and its new address

> **Shipped 2026-12-16. Historical document.** It records the intent and the
> decisions, and is not kept in sync with the code. What applies today is in
> `ppr/processes/maintain-ppr/SKILL.md` ("After any change").

Status: **done** · revision 1 · 2026-12-16 · history in §9

The tool was renamed AKOP Core and its repository moved to
`github.com/ale-kop/akop-core`. This repository takes the renamed script and
the new address.

---

## 1. Where we start

- `ppr/processes/maintain-ppr/scripts/ppr.mjs` differs from AKOP Core's only
  in its first comment line, which still says "PPR".
- `ppr/processes/maintain-ppr/SKILL.md` links `github.com/ale-kop/ppr`.

## 2. Decisions

1. The repository is renamed `akop-core` (owner, 2026-12-16: "pode fazer");
   GitHub redirects the old address.

## 3. The change

The script is copied over from AKOP Core; the link points at the new address.

## 4. Tests

`composer test`, `PprStructureTest` included.

## 5. Delivery

| phase | content | done when |
|---|---|---|
| 1 | the two files above and this spec (done) | merged and pushed |

## 6. Docs to update with the code

none beyond §3

## 7. Out of scope

none

## 8. Open questions

none

## 9. Revision history

- **r1, 2026-12-16.** First draft, shipped in the same commit.
