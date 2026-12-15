---
description: "The proactive watch: watch:scan, the Acompanhamento board, watch:notify, evidence lines"
paths:
  - "app/Support/Watch/**"
  - "app/Services/Watch/**"
  - "app/Actions/Watch/**"
  - "app/Enums/Watch*.php"
  - "app/Models/Watch*.php"
  - "app/Http/Controllers/Watch*.php"
  - "app/Http/Requests/Watch/**"
  - "app/View/Components/Watch/**"
  - "app/Mail/WatchDigestMail.php"
  - "app/Console/Commands/WatchNotifyCommand.php"
  - "app/Console/Commands/WatchEvaluateCommand.php"
  - "resources/views/emails/watch-digest*"
  - "resources/views/watch/**"
  - "resources/views/components/watch/**"
  - "resources/js/modules/watch-board.js"
  - "app/Console/Commands/WatchScanCommand.php"
  - "config/watch.php"
  - "tests/Feature/Watch*.php"
  - "tests/Support/watch.php"
---

### The proactive watch — nothing is invented, and nothing is missed in silence

iSol reads its own cadernos for open tasks, missing owners, expirations and
routines, and keeps them on a board, "Acompanhamento" (`/watch`). Spec:
`ppr/progress/proactive-watch.md`. Phase 1 is coded.

`PageReader` (numbered, redacted lines) → `CandidateFilter` (no model) →
`WatchExtractor` (the model) → `WatchItemValidator` → `ReconcilePage` (the board), or
`ScanReport` with `--dry-run`.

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
- **The board is for what can harm a system** (`WatchRisk`, the user's call), not for the
  inner work of each application. The model judges each task, PHP decides what that
  means, and no judgement means Triagem. It does not use the catalog's `status`: systems
  in production are still "Planejado" there.
- **Stems match at the start of a word** ("dependente" is not "pendente"). Widen
  them freely; narrow them only against the positives in the tests.
- **The tests use a fake model.** They say what happens to an answer, not that
  the model gives the right one. After changing the prompt or the model, run
  `watch:evaluate` where the real cadernos are (the dev database usually has none): it
  compares a new reading with the board and stores nothing.

### The board — the page owns the facts, people own the work

- **Two writers, never mixed.** `ReconcilePage` refreshes what the page says;
  `WatchBoard` changes column, owners, labels, date and review, and writes the
  history. Those columns are not fillable. A rescan never touches them, except to fill
  owners when there are none, conclude, or open the next cycle.
- **A card is found again by its lines, never by its title** (`ItemPairing`): the model
  rewords the title on every reading.
- **The text outranks the model.** A card the model did not bring back is checked
  against the page's own lines before anything is said about it. A failed reading
  reconciles nothing.
- **When in doubt, show it.** A duplicate card costs a click and a hidden task costs the
  task, so an item that brings a line no card has is new.
- **"Possibly old" is a query** (`scopeStale`), not a column: time passes on a page
  nobody edits. `onBoard` excludes it by subquery, since negating a comparison with
  null drops the row.
- **Every mutation answers with the board and the panel**, carrying `filter` in the
  action URL. A new one extends `WatchActionRequest`.
- **What changes the replies' cache key** (the prompt, the text `PageReader` emits, the
  filter, the choice of sections) makes the next full run pay for every page again.

### The mails — each thing once, and a Monday always has one

- **A warning counts as given only when its line was in the mail.** `Digest::$alerts`
  holds what was shown; what a long list cut goes out the next day.
- **The week's first mail is the summary**, whatever the day. No mail on a Monday means
  the watch, the scheduler or the queue stopped.
- **The digest is plain arrays**, built in the command: the queue draws it later and must
  not find a different board.
- **Anything quoted goes through `MailQuote`.** A mail leaves iSol.

### Kanban and list are one markup

- **The view is `data-ak-watch-view` alone**, outside the slot and kept in the browser.
  The server never knows it, so no answer has to carry it. Style the Kanban with the
  `kanban:` variant (`app.css`); do not add a second template.
- **`WatchItem::boardOrder()` is the only order**, for the screen and for `arrange()`. If
  the two differ, a card lands where nobody dropped it.
- **`before` present means dragged** (empty: last); absent, a move from the panel, which
  leaves the item unplaced, at the top.
- **A filtered board still renders its empty columns**: they are where a card is dropped.

### Fora do critério — iSol leaves out, only a person takes away

- **A new task outside the criterion is a card dismissed as `OutOfScope`**, listed in its
  tab. A card already on the board only leaves by a person's answer (`ReviewOutside`),
  and one a person touched (`kept_at`) is never even offered.
- **It comes back by itself** when a later reading gives it a real risk, not on a doubt,
  and the next mail says so. What a person dismissed never does.

### Rules ("Ensinar o iSol") — what one may not do matters more than what it does

- **A rule only stops NEW cards**, of its kind, in its scope. `WatchItemValidator` checks
  the model's `rule` mark against the rules that reading was given; a mark that does not
  check out hides nothing.
- **What it holds stays visible**: a card dismissed with `dismissed_by_rule_id`, listed in
  "Regras". Never drop a held item in silence.
- **The rules go in the user prompt.** In the system prompt they would change every page's
  cache key.
- **`TeachRule` asks `WatchRule::candidates()` again** for the ids of the form. A confirmed
  item is out of reach of any rule.
