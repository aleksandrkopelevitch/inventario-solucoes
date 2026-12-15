# Proactive iSol — what expires, what has no owner, what is still open

Status: **in progress — on hold** · revision 18 · 2026-12-15 · paused by the user's call; phase 1 is coded: reading (1a), the board (1b, 1c), rules (1d) and mails (1e); phases 2 and 3 not started · history in §15

Today iSol only answers when it is asked. This spec has it read its own
documentation and catalog, and speak first about:

- **open tasks** that the pages list as pending, with or without a deadline;
- **missing owners**: a task, a credential or a solution nobody answers for;
- **expirations**: credentials, client secrets, certificates and contracts,
  announced ahead of time with what the page says to do and whom to call;
- **recurring tasks** a person must perform, announced before they are due.

Open tasks and missing owners are the core, beside expirations, as long as they can
harm a system: the inner work of each application stays out (§3.5; both the user's
calls, 2026-12-07). Everything lands on one screen, **"Acompanhamento"**, seen as
a Kanban board or as a grouped list (§8), and phase 1 also mails it to
`aleksandr.kopelevitch@leomadeiras.com.br` (§7).

**Out of scope: integrations that stop working.** Refused calls, silent
schedules and execution errors belong to the **Log Analyzer**, another Leo
project that will be added to iSol later. §9.1 keeps the one seam it needs.

The rule that shapes the design comes from the request itself: **nothing is
invented.** Every extracted item carries a verbatim quote from a page, and a
date, a period or an owner that is not written in that quote is rejected before
it is stored (§4.4). When iSol still gets one wrong, "Não é para o iSol acompanhar" on the card
teaches it a rule (§4.6).

---

## 1. Where we start

### 1.1 In the code

| piece | today |
|---|---|
| mail | works in production; one precedent, `DigibeeSessionExpiredMail` (queued, Markdown), with its recipients in `services.digibee.monitor.session_alert_to` |
| scheduler | `routes/console.php`, runs as `www-data`; every entry uses `onOneServer()->withoutOverlapping()->runInBackground()` |
| LLM | `laravel/ai`, configured through `services.documentation_ai` (Gemini Flash today) |
| section text | `DocumentationSearchService` keeps, per caderno, one entry per H1–H3 section with its anchor, trail and text split into **prose / table / code** buckets, built from the RENDERED html, so a protected value shows as a lock |
| secrets | `SecretText::mask()` is the rule for every surface that hands a page's text to somebody (`docs-secrets.md`) |
| catalog | `Solution` has `criticality` and `contract_status` (Contratado / Sem contrato / Cartão / Sem informação) but **no contract dates**; `person_solution.role` ∈ technical, business, manager, support, key_user, vendor_contact; `vendor_company_id` |
| people | `Person` is the catalog record, linked to an account by `people.user_id`; an owner is a `Person`, since most owners have no iSol account |
| access | a level per `AccessModule` (`canView()` / `canEdit()`); `ModuleAccessCrawlTest` requires every new GET route to be mapped |
| board UI | no Kanban or drag library. Native drag handles exist in `docs-tools/cards.js` and `tabs.js`; per-viewer preferences use `localStorage` (`solutions-sheet.js`); details open in `#side-panel` |
| literals | `LiteralVault` detects opaque tokens written in clear text, by shape or by length and entropy. It is tuned to leave identifiers alone and misses many API keys: of 2,000 random keys shaped like Cyncly's (base64 of a UUID), it caught 707 |
| Digibee | the server's "Sessão Digibee" (`DigibeeMonitorSession.expires_at`) reads production executions and logs; `ServerSession::alarm()` mails only AFTER it lapses |
| times | stored UTC, shown in `app.display_timezone` = America/Sao_Paulo |

### 1.2 In the documentation (read through the MCP on 2026-12-05 and 2026-12-07)

The search covered every caderno, published or not. These are the findings the
design has to handle, and they are the acceptance set (§11).

**Should become open tasks.** Three pages keep a table with "Responsável" and
"Status" columns. Together they hold **23 open items: 1 has a deadline, 9
have clear owners by the rule of §4.4, 7 name people without making clear who
answers, and 7 name only a team**:

| page | open | what it says |
|---|---|---|
| `arquitetura/cati-181126-servidor-pdv-mobile` § Tarefas e pendências após o CATI | 9 | Task 4, updating SIAC in production: "Prazo: **18/12/2026**", Em andamento, owned by Elaine Cristina and Juciane Silva (the page was corrected on 2026-12-07), a prerequisite of the tax reform and of the Smart POS. Task 3: "Responsável a confirmar", although it names a person. Task 5 says "Rollout **a partir de** 07/01/2027", which is a start, not a deadline. Deadlines and starts are written in "Observações", not in a column of their own. |
| `arquitetura/cati-181126-endoflow` § Tarefas para voltar ao CATI | 7 | 2 more are "✅ Resolvido" and must not enter. No deadline. Several rows name two or more people. |
| `integracoes-cyncly/integracao-promob-supplier-portal-lsm` § Pontos em Aberto / Riscos | 7 | 1 more is resolved. Every row names a team ("TI Infraestrutura", "TI Sistemas / Cyncly") and never a person. No deadline. |

`integracoes-digibee/analise-split-sap-e-viasoft` § 5 has six more, from a
meeting on 14/05/2026, two of them owned only by "Time"; they may be stale. Seen
only as search hits, to be read during calibration: the action plan in
`arquitetura/cati-260826-jornada-de-fabrica-cortecloud`, and the open points in
`freshdesk-integracoes`, `integracoes-access-one`, `integracao-inobag` and the
Amigo Leo crisis page of `produtos-digitais`.

**Leo's own rule for an owner** is in `arquitetura/cati` § 9.2, for the
conditions of an approval: "Dono: Uma pessoa. Nunca duas, nunca uma área" and
"Prazo: Data, não período". This spec keeps the half that matters most, a team is
not an owner, and allows more than one person: Elaine
Cristina and Juciane Silva answer together for the SIAC update (the user,
2026-12-07).

**Should alert (expirations with a date):**

| page | what it says |
|---|---|
| `amigo-leo/amigo-leo` § Autenticação e renovação de tokens | SendClientB Bearer token, PRD and HML, "válido até **01/12/2027 14:09**". Steps: open an RD with Devpartner ahead of time; change the SAP header and the Digibee account `api-key-amigo`, then redeploy `zfl-cadastro-amigo-leo`. The page's own history: the previous tokens expired on 28/11/2026 15:47, and the failure showed in SAP only as "An internal error occurred". |
| `endoflow/infraestrutura-entrega-e-seguranca` § Segredos e configuração | "O segredo do cliente do Entra ID expira em **24/11/2027** (alegação do repositório)". The page says nothing about how to renew it. |

**Should alert (recurring human tasks):**

| page | what it says |
|---|---|
| `amigo-leo/amigo-leo` | "A cada 6 meses, o Marketing (Edna) passa um excel pro SAP (Matheus Heoloany)…". There is a period but **no anchor date**. |

**Should enter with something missing (§3.2):**

| page | what it says |
|---|---|
| `pdv-online/visao-as-is` § 9.4 | S-01: "Onde ficam os certificados digitais (um por CNPJ de loja…) e o CSC de cada UF; **quem renova**", still to be confirmed with Fiscal / CTech. These certificates sign every NFC-e. |
| `integracoes-cyncly/…` § Pontos em Aberto | item 7 "Definir política de rotação das API Keys", 🔵 A iniciar; the API key section asks for "rotação periódica" without a period. |
| `produtos-digitais/…leoplan-by-cortecloud-tech-integracoes` § 14 | "rotação trimestral" of the Cortecloud credentials, written as a **recommendation**. |
| `endoflow/infraestrutura-entrega-e-seguranca` | HTTPS ends "com o certificado coringa da Leo", but no page gives that certificate's expiry date. |

**Must NOT alert. These are the negative examples the prompt and the tests
carry:**

| page | why not |
|---|---|
| `allstrategy` "auth_token expira em 30 segundos"; `integracao-inobag` `ExpiresAt` / refresh token; `freshdesk-integracoes` links "validade de 15 minutos" | runtime lifetimes a pipeline renews by itself |
| `lmp` `"ExpirationDate": "06/2025"`; `freshdesk-integracoes` `"dataExpiracao": "2026-06-30"` | sample payloads (code bucket) |
| `dados-bigquery-gcp` / `google-cloud-platform-gcp` columns `DT_VALIDADE`, `dVenc`, `datven`… | field descriptions in a data catalog |
| `integracoes-leo-360` "prazo de expiração da cotação" (24 h) | a business rule, in a caderno marked "Inativo / Histórico" |
| `accessone-iam` "Rotação periódica obrigatória conforme política interna" | end-user password policy with no period |
| `digibee-documentacao-da-plataforma` "session will expire every 60 days" | the vendor's product documentation |
| `amigo-leo` jobs ZCSCRMR0012 (03h30), _REPROC (5h), ZCSCRMR0011 (every 30 min) | machine schedules, not human tasks. Watching them run is the Log Analyzer's job. |
| "dependente", "independente"; the Freshservice status "Pendente Fornecedor"; status columns in data catalogs | the stem "pendente" without any open work behind it |
| rows marked "✅ Resolvido", "Concluído", "Feito" | closed work |
| `rascunho` "Rotina de Acompanhamento FinOps — Trimestral" | a template in a draft caderno |

**The word "contrato".** Of its 344 hits, nearly all mean an API contract
(payloads, SOAP). Commercial contract dates do not exist in the published base
nor in the catalog. Contracts therefore enter through manual items (§6.3),
not through extraction.

**The catalog.** Of 86 solutions, only 13 have a criticality. SAP S/4HANA, SVL
and Digibee have none, so a check limited to "critical solutions" would skip
the ones that matter most. How many solutions have no responsible person was
not counted; `watch:scan --dry-run` will print it.

**Clear-text credentials.** The published Cyncly page showed API keys, production
included, in a table and in a cURL example, outside `{% secret %}`. They were
protected on 2026-12-07, but nothing stops the next page from doing the same, so
masking protected values is not enough (Decision 7).

## 2. Decisions

1. **The documentation owns the facts; the board owns the work.** The quote,
   the date and the status written on a page come from the page, and only
   editing the page changes them. The column, the owner, the labels and the
   order belong to the board, and a rescan never overwrites them. When the two
   disagree, the card says so (§4.5).
2. **No date, period or owner exists unless it is written in the quoted
   evidence or set by a person.** The model cites LINES by number and PHP takes
   the text from the page, so a quote cannot be a paraphrase. A date, period,
   owner or status must be found inside those lines, and only PHP parses it
   (§4.4). Dates are never derived ("emitido em X, validade de 1 ano"): no page
   read so far needs it.
3. **Owners are people, never a team.** A row that names only a team, or nobody,
   is "Sem responsável". One that names only people, with nothing to tell them
   apart, has them all as owners. One that mixes who answers with who helps ("X,
   com Y"), or says "a confirmar", is "Responsável a confirmar", with the quoted
   names offered as suggestions: a person picks among them, iSol never does.
4. **A fact reaches the board and the mail without waiting for review**,
   labelled "detectado automaticamente" until somebody confirms it. What the
   user wants to avoid is a silent miss; thanks to (2), a false positive costs
   one card and one "Descartar". A **recommendation** or an **open question**
   also gets a card, in "Triagem", but it has no deadline alerts until a person
   confirms it.
5. **Instructions and contacts are QUOTED or LOOKED UP, never written.** "O
   que fazer" is a list of excerpts from the page plus the link to the section.
   "Quem acionar" is (a) the names the excerpts mention, resolved against the
   catalog by exact folded match, or else kept as quoted text, plus (b) the
   catalog's people and vendor for the caderno's solutions. When the page has
   no procedure, the card says so.
6. **Scans happen when a page changes, and prose and tables are read, not
   code.** A page is read again only when its masked content hash changes, so
   an unchanged page cannot change its answer between two runs. Skipping the
   code bucket removes the sample payloads of §1.2 before any model sees them.
7. **The model never sees a credential, protected or not.** `SecretText::mask()`
   runs first, then `LiteralVault`'s detection, then a rule by CONTEXT that the
   vault lacks: a token of 16 or more characters, with letters and digits, whose
   line, table row or column header names a key, token, secret or password is
   redacted whatever its entropy. It may redact too much, which costs nothing
   here, because this text is only read for dates and tasks. An excerpt may hold
   the placeholder that took the value's place: refusing it would lose the task
   written beside the key. Finding such a literal raises a card of its own, "Credencial em texto aberto na página",
   which names the page and section and never the value.
8. **Columns say where the work is; labels say what it is about.** An item is in
   exactly one column and has any number of labels. Neither ever sets the other.
9. **One digest a day, sent only when there is something new; one summary a
   week, always sent.** The Monday mail goes out even when nothing is due, so
   it doubles as the watcher's heartbeat.
10. **Each caderno can be switched on or off**, whether or not it is published
    (Q1), so admins can silence the ones that only add noise.
11. **Corrections become rules in the database, written with a person and
    visible in what they hide** (§4.6). Nothing is learned silently, and no rule
    hides an item without leaving a trace.

## 3. What is watched

### 3.1 Kinds

| kind | example | deadline alerts |
|---|---|---|
| `task` | a pending row in a table, a point "em aberto", a commitment with a date | when it has a date |
| `expiration` | token, client secret, certificate, contract end | yes, once it has a date |
| `recurring` | "a cada 6 meses o Marketing envia…" | once it has an anchor, from the page or from a person |
| `ownerless_solution` | an active solution with no person in the roles technical, manager or support | no; computed from the catalog, no model |
| `exposed_literal` | a credential in clear text on a page | no; mailed once, at the top of the next digest |

Every item also records a `statement_type`: `fact`, `recommendation`,
`open_question` or `historical`. A `historical` statement ("Os tokens anteriores
venceram em 28/11") and a row already closed when first seen are discarded.

**Phases of a project are not tasks** (the user, 2026-12-07): "F7 Testes
integrados" or "Fase 3: pipelines de estoque" belongs to the project's own
schedule. A pending decision, a meeting action or a go-live checklist item on a
project page still is one. The model marks them (`project_phase`), PHP leaves
them out, and the dry run lists their titles so a wrong mark can be seen.

`ownerless_solution` covers every ACTIVE solution whatever its criticality,
because criticality is mostly empty (§1.2). To keep 86 solutions from flooding
the board, these are **one card per board, not one per solution**: "N soluções
ativas sem responsável", whose panel lists them with a link to each. It closes
itself at zero.

### 3.2 What is missing

A gap is not a kind. It is computed on every open item and shown as a flag:

| flag | when |
|---|---|
| **Sem responsável** | no owner set, and the page names no person |
| **Responsável a confirmar** | no owner set, and the page names people, but not clearly enough to assign (§4.4) |
| **Sem data** | no `due_at`, for a task or an expiration; no anchor, for a recurring item |
| **Sem procedimento** | no `instructions`, for an expiration or a recurring item |

Filling the gap clears the flag. An owner is set on the card; a date or a
procedure on the page, or on the card when the page cannot hold it.

### 3.3 Old items

Pages about a past crisis or project keep their "pendente" forever. An item is
**possibly old** when its deadline passed more than 120 days ago
(`watch.stale_after_days`) or, for a task with no deadline, when the newest date
written on its page did. `updated_at` is not used: an import or a fixed comma
changes it. A page without dates is never old, unless its title says
"deprecated" or "obsoleto": its tasks are then old whatever the dates.

On the board these items do not enter the columns. They wait in a list grouped by
page, "Possivelmente antigos", where a person brings back what is still open and
dismisses the rest of the page at once. They are never mailed one by one; the
Monday mail gives the count.

### 3.4 Open questions are a checklist

The first full run gave 212 current items, 132 of them open questions, 36 on the
Inobag page alone. One card each would bury the tasks. So the `open_question`
items of one page that have neither owner nor date are **one card with a
checklist** (the user, 2026-12-07): "Perguntas em aberto: Integração de estoque de
Uniformes (36)". That run would have shown about 106 cards.

- Each question stays an item of its own, with its quote, link and history. The
  card is how they are shown, so the reconciliation of §4.5 does not change.
- Ticking a question concludes it. The card is done when every one is.
- A question that gets an owner or a date, on the page or on the screen, leaves
  the checklist and becomes a card.

### 3.5 What belongs on the board

"Não podemos ficar controlando tarefas internas dos apps. Queremos controlar atividades
críticas que possam prejudicar o funcionamento dos mesmos" (the user, 2026-12-07, about
an EndoFlow screen change). So the model says what happens if nobody does each task:

| `risk` | meaning | where it goes |
|---|---|---|
| `system` | a system in use may stop, fail, lose data or become irregular | board |
| `exposure` | data or passwords stay exposed | board |
| `ownerless` | a system is left with nobody to answer for it | board |
| `unsure`, or no answer | it may, and the page does not make it clear | Triagem |
| `project` | missing for something not in use yet, and no threat to what is | board with a date, else left out |
| `internal` | none of these: a change of screen or rule, a field, a document, a meeting | left out |

Expirations and routines are not judged. A system counts as in use unless the page says
otherwise. The catalog's status is not used: Entra ID and Viasoft are "Planejado" there.

**Nothing disappears.** What is left out is a card dismissed as `out_of_scope`, listed
with its reason in the **"Fora do critério"** tab, where a person can bring it to the
board. The Monday mail counts the week's. When a later reading gives it a real risk or,
for a project, a date, it returns by itself and is mailed as new.

**What is on the board leaves only by a person's answer.** The same tab lists first the
open cards that would not enter today and that nobody has touched, all ticked. The ticked
leave; the others are confirmed and not asked about again.

The risk left here: a project goes live, its page is not edited, and what was pending
stays out.

## 4. Extraction

### 4.1 Scope

Pages of the cadernos with `notebooks.watch_enabled`, published or not (Q1), whose
title or text changed since the last successful scan (`watch_page_scans`). A failed
scan keeps no hash, so the page is read again on the next run. The dry run reads
the unchanged pages too.

### 4.2 Pre-filter (PHP, no model)

`PageReader` turns the rendered page into sections (H1–H3, with the real
anchors) of numbered lines: one per sentence or list item, one per table row
(`Coluna: valor | …`). The search index is not reused, because it flattens a
table into words, and here the row is the unit. Code and diagrams are left out.

`CandidateFilter` keeps a section when a line or the heading has one of the
stems of `config/watch.php` at the start of a word (open work, expiration,
periodicity), when a table has both a responsible and a status or deadline
column, or when a line has a full date from the last 180 days or the future. A
page with no candidate section costs nothing. Only the candidate sections go to
the model, with the page title and the caderno's solutions for context.

The list is in `config/watch.php`, along with a test that each §1.2 positive
passes the filter. That test exists because the cost of the filter is a miss,
and a miss is the thing this feature is for.

### 4.3 The model's contract

One call per page, split between sections past `watch.max_chars_per_call`. The
PT-BR prompt (`WatchPromptBuilder`) states the rules, with the §1.2 negatives as
examples. The model answers with JSON in text, like the repo's other AI features:

- `kind`, `statement`, and `title` (PT-BR, the only thing it writes);
- `evidence`, `impact` and `instructions`: line NUMBERS;
- `due`, `period`, `last_done`, `owner`, `status` and `source_note`: copied from
  the cited lines, never converted or computed;
- `owner_is_person`, which only chooses between two flags and never assigns;
- `project_phase`, which leaves a task out (§3.1), and `risk` (§3.5);
- `contacts`: names as written;
- one item per table row, done ones included, with the row's status.

A reply is cached by model, prompt and text for `watch.reply_cache_days`, so an
interrupted dry run resumes, and a change in the validator is tried for free.

### 4.4 The validator (PHP, deterministic: the anti-invention guard)

**The item is rejected**, and listed with the reason, when it has an unknown
kind, cites no line or a line that was not sent, or is a
routine without a period of days or longer (minutes and hours are a machine's).

**More than 12 cited lines are cut to the 12 nearest the item's own line**, and
noted, so a date and an owner cannot be joined from two ends of a page. For an
expiration, the item's own line is the one with the date.

**Only the literal is dropped**, and noted on the item, when it is not in the
cited lines, when a date is incomplete or impossible, or when it is a start ("a
partir de", "desde", "emitido em"). The task stays, as "Sem data" or "Sem
responsável": dropping it would be the silent miss this feature exists to
prevent. A title with a number the evidence lacks is replaced by the evidence.

**PHP, not the model, decides that a row is done** (`SourceStatus`), or that a list
item is, by its checkbox (`- [x]`). A done row
and a `historical` statement are counted and not listed.

Owners are filled automatically only when `owner_literal` is nothing but full
names, one or more, joined by "e", "+" or a comma, each matching exactly one `Person`
(folded), and neither the cell says "a confirmar" or "a definir" nor the row
"responsável a confirmar":

| the page says | result |
|---|---|
| "Elaine Cristina" | one owner |
| "Elaine Cristina e Juciane Silva" | two owners |
| "Elaine Cristina e Juciane Silva, com Amauri Costa" | Responsável a confirmar: who helps is mixed in |
| "Amauri Costa (envia o ajuste); Aleksandr Kopelevitch (atualiza…)" | Responsável a confirmar: each does a part |
| "Amauri" | Responsável a confirmar: a first name alone |
| "TI Sistemas" | Sem responsável |

If one name in the list is not in the catalog, none is assigned.

Dates without a time get 09:00 America/Sao_Paulo. A time that is written
("14:09 (horário de Brasília)") is kept.

### 4.5 Reconciliation

**An item is recognised by the page's lines, never by its title.** The model words
the title anew each time. Over the 35 pages with current items in both complete
runs of 2026-12-07, 73 of 205 items kept their title, 143 kept their first line
and 193 shared at least one cited line with an item of the earlier run. Line
numbers are not used either: rows are reordered.

A page whose text did not change is not read again, so this only matters after an
edit. The new items of the page are then paired with its cards, one to one and
within the same kind, the strongest pair first:

1. the same own line (`fingerprint`, a hash of its folded text);
2. the same line once its dates are set aside, and for a table row its status and
   owner cells too: those are what an edit changes;
3. the most cited lines in common, ignoring a line that several cards cite and
   only for a card still open;
4. exactly one card and one item left in the same section.

An introduction ("Pendências:") is never an item's own line while the item cites
another. An item left without a pair is new when it brings a line no card has. A
card left without one is gone only when its line is: if the text is still there, the
model just read it differently. On a rescan:

| the page now says | the board does |
|---|---|
| the same | nothing |
| a new date for an expiration or a recurring item | closes the current cycle in "Concluído" ("renovação registrada") and opens the next one, inheriting owners, labels and confirmation |
| a new deadline for a task | updates the card, logs "prazo alterado na página", and restarts its thresholds |
| the row is done | moves the card to "Concluído", logged as done by the documentation |
| the item is gone | flags the card "Sumiu da página" and stops its deadline alerts; a person concludes or dismisses it |
| still open, but the card is in "Concluído" | leaves the card there, flagged "Página ainda não atualizada", with a link to the editor |
| a dismissed item, unchanged | nothing; it stays dismissed, with or without a rule |

A paired card keeps its title, column, owners and labels. A pair made by step 4 is
written in the log, since it is the one that can be wrong.

**The same work on two pages** is common: the meeting notes and the project page,
or two versions of one analysis. The panel of an open item SUGGESTS up to three
open ones of the same kind, on other pages, whose titles share half their words. A
person confirms (approved by the user, 2026-12-07). The card then keeps both quotes and both links, and is done
only when every page says so or a person concludes it. Nothing is joined without a
person: a wrong join hides a task.

### 4.6 Learning from corrections

**The gesture.** "Descartar" asks why: **Não é para o iSol acompanhar**, Já foi resolvido, Não se
aplica mais, Duplicado. The last three are about this item and teach nothing.
The first one dismisses the card at
once and offers **"Ensinar o iSol"**:

1. The person says why in one sentence: "isso é status de chamado do
   Freshservice, não uma pendência nossa".
   They also choose how far it holds: **esta página**, **este caderno** (the default)
   or **toda a documentação**.
2. The model drafts a rule from the sentence and the quote, in PT-BR.
3. iSol shows what the rule would do: "Esta regra também tiraria estes 4 itens do
   painel", listed. It is the same model call,
   over the open items in scope. One that a person confirmed is out of its reach.
4. The person edits, unticks what should stay, and saves. The ticked items are
   dismissed by the rule; an unticked one is confirmed, and the rule keeps it as a
   counter-example.

Skipping "Ensinar o iSol" is fine: the item stays dismissed (§4.5), and only
similar ones may come back.

**How a rule acts.** Active rules in scope are added to the extraction prompt,
each with its id, its quote and its counter-examples. The model does not drop a
candidate in silence: it returns it like any other, with the rule's id.
The rules go in the page's prompt and not in the system prompt, so a page that none
reaches keeps its cached reply. PHP then checks that the rule is active, in scope and covers that
`kind`. If any check fails, the item goes to the board as usual. A rule only stops new
cards: one already on the board stays until a person dismisses it. A rule covers
only the kind it was taught on, so one taught on a task can never hide an expiration,
and no rule can hide an `exposed_literal`.

**How a bad rule is noticed.** The fear here is a rule that is too broad and hides
real work. Each item held back is stored as a card dismissed by the rule, and the **"Regras"** tab shows every
rule with its author, scope, count and the items it held. "Isto é para acompanhar"
on one of them puts it on the board and saves it as a counter-example. The
Monday mail gives the week's count. Switching a rule off brings back what it was
holding.

**Who.** An Editor of the documentation teaches rules for a page or a caderno; a
rule for the whole documentation needs an admin.

**When pages are read again.** A new rule needs no rescan, since step 3 already
dealt with the open items. Neither does switching one off: the cards it held are
there, and come back unless their text is gone from the page. It is not switched on
again; teaching it anew shows its effect first.

**Why the database and not a Markdown file.**

| | database | Markdown in the repo | Markdown page in a caderno |
|---|---|---|---|
| who changes it | an editor, on the card | a developer, with a deploy | an editor, by hand |
| scope, author, on/off per rule | yes | by convention | by convention |
| shows what each rule hid | yes | no | no |
| preview before it takes effect | yes | no | no |

The rules are still plain sentences. The
general rules of §4.3 stay in the code's prompt, since they change with it.

**What this is not.** The model is not trained. It reads the rules on every scan,
so a rule works from the next scan on and stops when it is switched off. Rules
lower the error rate and do not bring it to zero. `watch:evaluate` shows the effect:
it reads the pages behind the board again with the current prompt, rules and model,
stores nothing, and lists the items outside the criterion, the ones it no longer finds, the wrong ones that came
back and what the board does not have. It is run when any of the three changes.

At most 40 active rules reach one prompt, the narrowest scopes first.

## 5. Data

### `watch_items`

The migration is the reference. What is not obvious from it:

- **`board_column`**, not `column`, which is a reserved word in SQL.
- **`fingerprint`** hashes the item's own line, `line_key` the same line without
  what an edit changes, `evidence_hashes` every cited line (§4.5). None is unique.
- **`due_at`** is the date in force; **`source_due_at`** the one the page states. A
  person sets the first only when the second is empty.
- **`page_newest_at`, `page_retired`**: what §3.3 is computed from at query time,
  since a page nobody edits still gets old.
- **`kept_at`**: a person acted on the item, so it is never "possibly old" again.
- **`page_state`**: in_sync, vanished, still_open, or closed (this page says done,
  one joined to it does not yet).
- **`joined_to_id`** points at the card that answers for this one.

The column and the review fields are not fillable: they change through `WatchBoard`,
which also writes the history. **`dismissed_by_rule_id`** is the rule keeping an item
off the board. If they are ever asked for: `lead_days` and `snoozed_until`.

### The other tables

- **`watch_item_person`**: the owners, one or more; unique per pair, both sides
  `constrained()->cascadeOnDelete()`.
- **`watch_rules`**: `text` (PT-BR), `kind`, `scope` (page, notebook, all), the caderno
  and page it was taught on, `example`, `counter_examples` (json), `source_item_id`,
  who wrote it, and who switched it off and when.
- **`watch_labels`**: `name` (unique, folded), `color` (from a fixed palette).
  Pivot `watch_item_label`, unique per pair.
- **`watch_item_events`**: `user_id` (null when iSol did it), `type` and `text`,
  the PT-BR sentence written when it happened. Comments included.
- **`watch_page_scans`**: one row per page: `content_hash`, `items`, `rejections`,
  `error`, `scanned_at`.
- **`watch_mails`**: each mail sent: `weekly`, `subject`, `numbers`, `sent_at`.
- **`notebooks.watch_enabled`**: boolean, default true, not in `$fillable`.

Each is its own migration.

## 6. Contacts, instructions, manual items

### 6.1 "Se vencer" and "O que fazer"

"Se vencer" opens each alert, because it is what lets a non-technical reader
decide how urgent the line is. It shows the `impact` excerpts. With none, it
shows the linked solution's name and criticality from the catalog, or is left
out. It is never written by the model. A manual item has a free-text field for it.

"O que fazer" shows the `instructions` excerpts, in page order, then "Ler na documentação" linking
to `/docs/{caderno}/{page}#{anchor}` (or the editor's URL for an unpublished
caderno). With no excerpt: "A página não descreve como renovar. Vale
registrar o procedimento lá." The second sentence is a nudge toward fixing the
gap (Decision 1).

### 6.2 "Quem acionar"

1. `mentioned_contacts` resolved by exact folded name against `people` and
   `companies` (`whereFolded()`); a person shows name, company, e-mail and
   phone from the catalog. An unresolved name stays as the quoted text ("Devpartner
   (via RD)").
2. "Responsáveis no catálogo": for the caderno's solutions, people with roles
   support, vendor_contact, technical and manager, plus the vendor company.
   For Amigo Leo that means `devpartner-amigo-leo` and its vendor.
3. If both are empty, the mail says so: "Nenhum responsável cadastrado".
   The solution then counts in the `ownerless_solution` card (§3.1).

These are people to CALL. The card's owner is the person who answers for the
work, and is never filled from this list.

### 6.3 Manual items (contracts, and anything else)

"Novo item" on the board and "Adicionar prazo" on a solution's page create an
item: kind, title, owners, date or period, solution, labels, instructions (free
text), contacts (catalog pickers). Manual items are the only way commercial
contracts get in, because their dates live nowhere in the base (§1.2). They are
marked as manual on the card and in every mail.

## 7. Alerts

### 7.1 Thresholds (config, per kind)

- expiration: 60, 30, 14, 7, 1, 0 days; then once a week while overdue
- task with a date: 14, 7, 1, 0 days; then once a week while overdue
- recurring: 7, 1, 0 days; then once a week while overdue, at most 4 times,
  until "Concluído"

A threshold already past when an item is first detected is not replayed; only
the nearest one is mailed. A task due on 18/12 and first found on 07/12
says "vence em 11 dias" once, then follows the schedule from 7. What was said last is
kept on the item with its date (`last_alert`, "2026-12-18:d7"), so a new date starts
over. A warning that did not fit in a mail was not given, and goes out the next day.

Items without a date have no thresholds. They are announced once, when they
appear, and then counted every Monday for as long as they stay open.

### 7.2 Mails (PT-BR, `ShouldQueue`, Markdown)

- **Daily**, only with something new. Sections: Credencial em texto aberto · Vencidos ·
  Vencem em até 7 dias · Próximos prazos · Novos itens (found by iSol since the last
  mail; the questions of a page are one line). Subject:
  `[iSol] Atualizar o SIAC em produção vence em 7 dias, e mais 3 itens`.
- **Weekly**, always sent. The numbers (em aberto, vencidos, sem responsável, sem data,
  concluídos em 7 dias, each with last week's); overdue and due in 90 days; new items;
  without an owner, oldest first; **Parados**, with no event for 30 days; and counts of
  what waits for a look: Triagem, flagged by the reconciliation, possibly old, pages that
  could not be read. Each item is in one section only.

Each list shows at most 10 items and links to the board. The very first mail is a weekly
one: the backlog arrives as counts and top tens, not as "new" lines.

A line has the title (a link that opens its card), owner or "Sem responsável", date and
days left, and the page. One with a deadline also has the quote, "Se não for feito", "O
que fazer" and "Quem acionar". `MailQuote` cuts what follows "senha:" and the like.

It is an HTML view, not a Markdown one: its text comes off the cadernos, and Markdown
would read it as markup.

Recipients come from `watch.mail_to` (`WATCH_MAIL_TO`, comma-separated), which defaults
to `aleksandr.kopelevitch@leomadeiras.com.br`. Empty sends nothing. Owners are not
mailed in phase 1 (§9.4).

### 7.3 Schedule (UTC, beside the existing entries)

| command | when | why then |
|---|---|---|
| `watch:scan` | daily 05:15 | after `documentation:search-warm` (04:00) so the index is warm, and after the Sunday Digibee import |
| `watch:notify` | daily 11:00 (08:00 BRT) | start of the day. The first of each week, normally Monday's, is the summary and always goes out; the others only with something new. `--weekly` sends the summary now |

`watch:scan` reads the changed pages one after the other in the foreground of its own
process: nobody waits for it, and the provider is asked one thing at a time. Each page
is stored as it is read, so a run that stops continues where it was. It then refreshes
the catalog card and moves items by date (§8.1). `--all` reads the unchanged pages too.

**`--dry-run`** touches no table and writes a PT-BR Markdown report to
`storage/app/private/watch/`: how a change of prompt is judged. Both take `--notebook=`
(repeatable), `--page=`, `--limit=` and `--fresh` (ignore cached replies), and stop
after five model failures in a row. `--no-model` (measure, for free) needs
`--dry-run`. A busy provider is asked again after 5, 15, 45 and 90 seconds before a
page counts as failed.

## 8. Screen "Acompanhamento"

One data set, two views, at `/watch`, with its entry in the rail. Reading needs
`canView(Documentation)`, since a card quotes pages that level already reads;
moving, assigning, labelling and creating need `canEdit(Documentation)`; the
"Cadernos acompanhados" tab is admin-only.

### 8.1 Columns

| column | what is in it | how an item gets there |
|---|---|---|
| **Triagem** | detected, waiting for a person to look | recommendations, open questions, tasks of unclear risk, exposed credentials, the catalog card, undated facts that name no person |
| **Programado** | nothing to do yet | dated items beyond their first threshold (the Amigo Leo token, until 60 days before) |
| **A fazer** | should be started | `watch:scan` moves items here from Programado at the first threshold; new facts that name a person or have a near date |
| **Em andamento** | somebody is on it | by hand; on detection, when the page says "Em andamento" or "Em análise" |
| **Aguardando terceiros** | stopped on a vendor or another area | by hand; on detection, when the page says "Aguardando" |
| **Concluído** | done | by hand or by the documentation (§4.5); shows the last 30 days |

On detection, a recommendation or an open question always goes to Triagem. For a
fact, the status written on the page decides first, then the date, then whether
anybody is named.

The set is fixed in phase 1, because the schedule and the reconciliation move
items between them. iSol moves an item by itself only from Programado to A fazer
and into Concluído; every other move is a person's.

Dragging to **Em andamento** without an owner is refused: the card goes back and its
panel opens, where the owner is chosen. An item detected as in progress on the page does enter without one,
flagged. "Descartar" (reason required, §4.6) is an action, not a column; dismissed
items are reachable through a filter.

### 8.2 Kanban and list

With a filter on, every column that found something is open.

A switch at the top, **Kanban | Lista**, remembered per viewer in `localStorage`.
The server sends one markup for both and the `kanban:` CSS variant draws it, so
filters, search, the panel and dragging are the same in both. A wide screen starts on
the Kanban.

- **Kanban**: a column per state with its count. A column can be collapsed to a
  narrow strip; Triagem, Programado and Concluído start that way, so the three
  working columns fit a laptop. A card has the title, labels, owners, date with
  days left, the flags of §3.2 and caderno › página.
- **Lista**: each column name becomes a **collapsible group** with its count,
  and its items are the rows under it, as sub-tasks. Row columns: title, labels,
  owner, date, origin. Groups follow the board's order; collapsed groups are
  remembered per viewer. Dragging a row to another group is the same move as
  dragging a card.

```
▸ Triagem (4)
▾ A fazer (2)
    Confirmar o link de pagamento        [PDV]                        Elaine Cristina            Sem data
    Avaliar com Segurança as APIs        [EndoFlow]                   Amauri C. e Miguel C.      Sem data
▾ Em andamento (1)
    Atualizar o SIAC em produção         [PDV] [Reforma tributária]   Elaine C. e Juciane S.     18/12/2026 · 11 dias
▸ Aguardando terceiros (1)
```

Every drag has an equivalent without a mouse: "Mover para" in the panel. On a phone the list is the default, and the board scrolls one
column at a time.

### 8.3 Labels

Created and coloured by editors, any number per item, the same set in both
views: a project ("Reforma tributária"), an area ("Fiscal"), a vendor. They
filter; they never move an item or change an alert. The kind and the flags of
§3.2 are **not** labels: iSol computes them, so nobody can remove "Sem
responsável" without setting an owner. They sit in the same filter bar, in a
group of their own.

### 8.4 Filters and the panel

Filters: kind, what is missing, label, owner, caderno, solution, horizon
(vencidos / 30 / 90 dias), origin. Two one-click ones stay visible with their
counts: **Sem responsável** (both owner flags) and **Vencidos**. The URL carries the filter, so a
mail can link to it.

A card opens in `#side-panel`: the quote and its link, source status and source
owner as written, "Se vencer", "O que fazer", "Quem acionar", owners picker, one
or more people (the quoted names that resolve to a `Person` come first; a missing person can be
created there by a catalog Editor), labels, date, "Mover para", comments and the
history. Actions: **Confirmar**, **Adiar**, **Descartar**, **Definir
referência** (recurring), **Corrigir na página** (opens the editor at the
section). Each is an Action behind a Form Request, answering with
`updatableSlots`.

A drag sends the item, the target column and the card it was dropped on top of; the
server numbers the column (`position`) and answers with the board. What nobody placed
comes first, the soonest date on top, so an arrival is never buried under an order
made before it. "Concluído" goes by when, the latest first. The open questions of a
page are dragged together. Two people moving
the same card: the last move wins and both are in the history.

### 8.5 "Cadernos acompanhados"

Each caderno's `watch_enabled`, its last reading, the pages that failed and its open
items. Switching one off hides its items; switching it on brings them back.

### 8.6 "Regras"

What iSol was taught (§4.6): each rule's text, scope, author, date, how many items
it is holding and which. Actions: switch off, and "Isto é para acompanhar" on a
held item. Everyone who sees the board can read it.

## 9. What comes after phase 1

### 9.1 Log Analyzer (a seam, not a feature)

Broken integrations are its job: refused calls, schedules that went silent,
error bursts. When it joins iSol, a finding that needs a person can become a
card, with `origin = log_analyzer`, its own fingerprint and the execution as
evidence. Until then nothing is built for it beyond keeping `origin` an enum and
`documentation_page_id` nullable. The Amigo Leo incident shows how the two
halves fit: this spec warns 60 days before the token expires, and the Log
Analyzer notices if it is refused anyway.

### 9.2 iSol's own Digibee session, before it lapses

`DigibeeMonitorSession.expires_at` is known, yet today's alarm fires only after
the lapse. Warning 24 h and 2 h before costs one scheduled check.

### 9.3 TLS certificates of documented public endpoints

The documentation is full of public HTTPS hosts (e.g.
`amigoleo-integracao-api-prd.campanha-amigoleo.com.br`,
`endoflow.leomadeiras.com.br`, `isol.leomadeiras.com.br`), and the
"Checklist Crise SVL" already lists "certificado SSL (expiração…)" as a crisis
check. A weekly TLS handshake (no request, no credential) to the hosts the
pages mention reads `notAfter` and turns it into an `expiration` item whose
evidence is the certificate itself. It can only reach hosts reachable from
iSol's server, which rules out internal ones like `http-gateway-internal`.

### 9.4 Telling the owner

Mail each owner their own items, with the weekly summary still going to the
phase 1 inbox; a Teams channel; a "Meus itens" filter for owners with an account
(`people.user_id`).

### 9.5 Catalog and MCP

`contract_status` = Sem informação and solutions with no criticality, as
computed cards like §3.1's. A read tool on the MCP (`list_watch_items`), so a
chat client can answer "o que está sem dono?", then writes through the existing
write log.

## 10. Security and privacy

- the model sees text with protected values masked and clear-text literals
  redacted (Decision 7). What is quoted later is taken from that same redacted
  text, so there is no second path for a value to leave by;
- detection by entropy can miss a short password in clear text. The mail and
  the board then show at most what the page already shows to the same readers,
  but the mail leaves iSol, so evidence from a row or sentence that names a
  password or key next to a value is cut at the value;
- the mail carries titles, quotes, names, e-mails and phones of people in the
  catalog, and links that need a Leo login. Phase 1's recipient is in Leo's
  domain. An empty setting sends nothing;
- the board shows who owes what to every account that reads the documentation,
  which by default is every Leo account (the user's call, 2026-12-07);
- a rule's quote comes from evidence that already passed the redaction, and the
  sentence a person types goes through it before reaching the model.

## 11. Tests

- **Validator**: a row gives a finding with its own text. A date or owner not in
  the cited lines, or "a partir de" as a deadline, is dropped and the item kept; an
  item citing no line or one that was not sent is rejected.
- **Owner resolution**: each row of §4.4's table, plus "a confirmar" in another
  cell of the same row and a list with one unknown name.
- **Rules**: a candidate skipped by a rule in scope is stored under it and is not on the board; one skipped by an unknown, disabled, out-of-scope or wrong-kind rule gets
  its card; switching a rule off brings its items back; "Isto é para acompanhar"
  creates the card; an Editor cannot save a rule for the whole documentation;
  the other dismissal reasons create no rule.
- **Pre-filter**: every §1.2 positive section passes, and a page with only code
  blocks does not.
- **Redaction**: the prompt built from a page with a fake key in a table does
  not contain it, and the `exposed_literal` card does not either. The fixtures
  include base64-of-UUID keys, which `LiteralVault` alone misses.
- **Reconciliation**: each row of §4.5's table, the reworded row included; a
  rescan never changes column, owner or labels otherwise.
- **Thresholds** (frozen time, `testing-time.md`): each crossing is mailed once;
  the first detection does not replay past ones; overdue repeats weekly;
  Programado moves to A fazer at the first threshold.
- **Mail**: the weekly one is sent with nothing due, the daily one is not; the
  backfill does not list every item as new; lists stop at 10.
- **Board**: both views show the same items for the same filter; a move keeps
  order; moving to Em andamento without an owner is refused by the server, not
  only by the screen; an item can have two owners; labels never change the column.
- **Policy**: a Documentation reader gets 403 on every mutation; the new routes
  are mapped in `ModuleAccessCrawlTest`.
- **Calibration, before shipping**: `watch:scan --dry-run` over every enabled
  caderno, reviewed against §1.2 and kept in §15.

## 12. Delivery

| phase | content | done when |
|---|---|---|
| 1a (coded) | `config/watch.php`, page reader, pre-filter, redaction, prompt, validator, `watch:scan --dry-run` | the dry run yields the 23 open tasks and the other §1.2 positives, and none of the negatives |
| 1b (coded) | migrations, models, reconciliation, old items (§3.3), checklists (§3.4), joining repeated ones (§4.5), list view, panel, owners, labels, manual items, `watch_enabled`, dismissal reasons | every open item can be given an owner, and a contract date can be added |
| 1c (coded) | Kanban view over the same data, drag in both views | the switch keeps filters and panel |
| 1d (coded) | "Ensinar o iSol", "Regras", `watch:evaluate` | a false task dismissed with a rule does not come back on another page in scope |
| 1e (coded) | `watch:notify` daily and weekly, schedule, `WATCH_MAIL_TO` | the first Monday mail arrives |
| 2 | §9.2 session warning, §9.3 TLS, §9.4 telling the owner | |
| 3 | §9.1 Log Analyzer, once it is in iSol; §9.5 catalog and MCP | |

Left out of 1b, with no phase yet: "Adicionar prazo" on a solution's page, the solution
and contact pickers of a manual item, routines typed by hand, the catalog's people
under "Quem acionar" (the panel shows the page's own words), the solution and origin
filters.

Left out of 1e: "Adiar", and thresholds per item. Left out of 1d:
editing a rule and copying them as Markdown.

The list comes before the Kanban because it is the cheaper half and already
delivers the core. The rules come before the mails, so the first weeks of
corrections happen on the screen and not in somebody's inbox. The SIAC update is
due on 18/12, before any of this exists, and is followed by hand.

## 13. Docs to update with the code

- `ppr/rules/proactive-watch.md` (new, with `paths:` covering
  `app/**/Watch*`, `config/watch.php`, the commands and the mails), plus its row in
  `AGENTS.md`'s table and a sentence in the opening paragraph;
- `docs-secrets.md`: add the extraction prompt to the list of masked surfaces;
- `README.md`: feature list;
- `routes/console.php`: comment block for the three entries.

## 14. Open questions

Settled by the user on 2026-12-07: the recipient
(`aleksandr.kopelevitch@leomadeiras.com.br`); the six columns, fixed in phase 1,
the first one named "Triagem"; the board is seen by whoever reads the
documentation and worked on by its editors.

Also settled on 2026-12-07, before 1b:

- **Q1.** Unpublished cadernos are watched too. Their links go to the editor.
- **Q2.** These start switched off: Digibee • Documentação e Contexto FlowSpec, the two
  "⚠️ … Inativo / Histórico", Dados • BigQuery • GCP, Google Cloud Platform (GCP) and
  Rascunho.
- **Q3.** The first warning comes 60 days before an expiration and 14 before a task.

## 15. Revision history

- **r18, 2026-12-15.** On hold, by the user's call. Nothing in this spec is being
  worked on; phase 1's code stays as it is, and phases 2 and 3 (§12) wait for the spec
  to be picked up again. The next step is still the one r17 left: `watch:evaluate`,
  then `watch:scan --all`.
- **r17, 2026-12-07.** The criterion (§3.5): only what can harm a system is followed.
  "Não é tarefa" became "Não é para o iSol acompanhar". The new prompt has not run on the
  real cadernos yet: `watch:evaluate` first, then `watch:scan --all`, which judges the
  cards already on the board.
- **r16, 2026-12-07.** Rules (1d), ahead of the first weeks of use, by the user's choice.
  No `watch_rule_hits` table: what a rule holds is cards that point at it, so it is
  found again, restored and kept in the history like any other.
- **r15, 2026-12-07.** The Kanban and dragging (1c). No `?view=`: both views are one
  markup. The AI features moved to Gemini 4 Hydrogen; a page is read again only when its
  text changes, so the board was not rebuilt by it.
- **r14, 2026-12-07.** First stored scan in production: 358 items, no failure. The mails
  (1e) were coded before the Kanban and the rules, by the user's choice: until then a
  deadline was only seen by whoever opened the board. No `watch_alerts` table; the
  last warning is on the item, and `watch_mails` says what is new since.
- **r13, 2026-12-07.** Third complete run: 358 items (139 possibly old), no rejection
  and no failure, the Amigo Leo token back; calibration closed. Q1 to Q3 settled.
  Phase 1b coded: the scan stores, the board is a list. The scan runs in the
  foreground instead of one queued job per page. What was left out is in §12.
- **r12, 2026-12-07.** Second complete run, new prompt: 425 pages, 362 items (144
  possibly old), 24 phases left out, the CorteCloud rotation found, the CATI of
  26/08 back among the current items. It rejected the Amigo Leo token's expiration
  for citing more than 12 lines; a long citation is now cut, not refused. The
  same page gives differently worded titles on each run, so **a card can never be
  matched by its title** (§4.5).
- **r11, 2026-12-07.** A ticked list item is done. The reader dropped the
  checkbox, so two finished items of the YTecnologia go-live list had come back as
  open tasks.
- **r10, 2026-12-07.** Open questions of a page become one card with a checklist
  (§3.4, was Q4). The 21 pages reported with possible credentials were checked one
  by one, most of them through search excerpts: no live password or key. One real
  value, a driver's push token in the ROUTEASY samples, is now protected. The rest
  were samples, URL paths, execution ids and pipeline names, and most of those are
  no longer reported. What is REMOVED before the model is unchanged.
- **r9, 2026-12-07.** First complete run: 425 pages, 372 items (160 of them
  possibly old), no page failed, no rejection. Against §1.2: the 23 open tasks,
  both expirations (SIAC is a task, due 18/12/2026) and the routine were found,
  and none of the negatives. Missed: the "rotação trimestral" of the Cortecloud
  credentials (the prompt now asks for a recommendation that has a period) and
  the wildcard certificate, which no page dates and is left to a manual item
  (§6.3). The certificates of the PDV (S-01) were found, among the old ones. Also
  changed: project phases are left out (§3.1), steps of a guide are not tasks, a
  question repeated at the end of its page is one item, and old means 120 days
  instead of 90, which had hidden the open actions of the CATI of 26/08. The
  new prompt has not run on the real cadernos yet.
- **r8, 2026-12-07.** A run over everything stopped at 125 of 425 pages (provider
  overloaded; the version before r7's retries) with 85 items, most of them from
  crisis and project pages of January to April. Old items are now listed apart
  (§3.3). Repeated work is joined, after a person confirms (§4.5). Settled by the
  user: points a page calls "conscientemente não resolvidos" are tasks, in
  Triagem, with no deadline alerts.
- **r7, 2026-12-07.** First real runs. Volume: 425 pages, 169 with something to
  ask, 175 calls, 762k characters. Four cadernos (arquitetura, integracoes-cyncly,
  amigo-leo, endoflow) gave 26 items and no rejection: the 7 of Cyncly, the 7 of
  the EndoFlow CATI, the Amigo Leo token and routine, and 10 that §1.2 did not
  list. But 9 of 25 pages were lost to an overloaded provider, the SIAC deadline and the
  Entra ID secret among them, so a busy provider is now asked again. An item links to its own
  row instead of the first line cited, and an exposed credential is described by
  what names it and its length. Seen and left for 1b: the same work written on two
  pages comes back as two items.
- **r6, 2026-12-07.** Matches the code of phase 1a. The model cites line numbers
  instead of quoting; PHP does all the date and period parsing; a bad literal
  costs the item that literal, not the item; derived dates are out. The tables
  move to 1b, since a dry run stores nothing and calibration may still change
  them. Checked so far with hand-written answers only: the three task tables of
  §1.2 give 23 open items, 9 / 7 / 7 by owner, and 3 closed.
- **r5, 2026-12-07.** A cell that names only people assigns all of them (§4.4);
  r4 allowed several owners but still asked about every pair. Counts redone.
- **r4, 2026-12-07.** Corrections teach rules, kept in the database (§4.6, §8.6).
  An item can have more than one owner. "Triagem" is the first column. Detection
  of clear-text credentials gains a rule by context, after measuring that
  `LiteralVault` alone misses most keys of the shape found.
- **r3, 2026-12-07.** Open tasks and missing owners join expirations as the
  core; "gap" stops being a kind and becomes a flag on any item. The admin list
  becomes the "Acompanhamento" board, Kanban or grouped list, with labels apart
  from columns. Broken-integration monitoring leaves for the Log Analyzer. New
  recipient, in Leo's domain. Clear-text credentials are redacted before the
  model, after some were found on a published page.
- **r2, 2026-12-06.** Alerts open with the business impact ("Se vencer", §6.1),
  after the business version of this proposal was written.
- **r1, 2026-12-05.** First draft, grounded on a search of every caderno
  through the MCP (§1.2).
