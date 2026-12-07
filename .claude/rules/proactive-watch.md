---
paths:
  - "app/Support/Watch/**"
  - "app/Services/Watch/**"
  - "app/Actions/Watch/**"
  - "app/Enums/Watch*.php"
  - "app/Console/Commands/WatchScanCommand.php"
  - "config/watch.php"
  - "tests/Feature/WatchScanTest.php"
---

### The proactive watch — nothing is invented, and nothing is missed in silence

iSol reads its own cadernos for open tasks, missing owners, expirations and
routines. Spec: `docs-and-specs/proactive-watch.md`. Only phase 1a exists:
`watch:scan --dry-run`, which writes a Markdown report and no table.

`PageReader` (numbered, redacted lines) → `CandidateFilter` (no model) →
`WatchExtractor` (the model) → `WatchItemValidator` → `ScanReport`.

- **The model cites line numbers; PHP takes the text.** Never let it return a
  quote: that brings back paraphrases and the matching to catch them.
- **Dates, periods, "done" and owners are decided in PHP** from words copied off
  the page. A date without a year is not a date. "A partir de" is a start.
- **A bad literal costs the item that literal, not the item.** The item is
  rejected only when no line stands behind it.
- **An owner is assigned only when the cell is nothing but full catalog names**
  (`OwnerResolver`). `owner_is_person` from the model picks a flag and never a
  person.
- **A table row is the unit.** That is why this does not read the search index,
  which flattens tables into words.
- **`ClearTextSecrets` removes more than it reports.** Removing too much costs
  nothing here; reporting too much makes a list nobody reads. A label counts
  from the column, the line, or a SHORT cell of the same row: a sentence that
  mentions a secret had flagged the file name in the next column. Fixtures
  generate their keys; never paste a real one.
- **A project phase is left out, and its title is listed.** The mark
  (`project_phase`) is the model's, so it must stay visible in the report.
- **Stems match at the start of a word** ("dependente" is not "pendente"). Widen
  them freely; narrow them only against the positives in the tests.
- **The tests use a fake model.** They say what happens to an answer, not that
  the model gives the right one. After changing the prompt, run the dry run on
  real cadernos (the dev database usually has none) and compare with spec §1.2.
