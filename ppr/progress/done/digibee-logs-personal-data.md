# Digibee log reads show personal data; credentials stay masked

> **Shipped 2026-12-16. Historical document.** It records the intent and
> the decisions, and is not kept in sync with the code. What the app does
> today is in `ppr/rules/digibee-knowledge-base.md`,
> `ppr/rules/split-fiscal-dashboard.md` and the README section on the
> Digibee logs.

Status: **done** · revision 2 · 2026-12-16 · shipped in one change · history in §9

Every Digibee log read masks CPF/CNPJ, e-mail, phone and any `document`-like
key, which makes the logs useless for the analysis they are read for — by an
agent or by a person: an order is found by a customer's CPF and then the CPF
reads `[cpf]`. The owner asked to lift that limitation. Credentials stay
masked; the one board served to people outside Leo (Split Fiscal's magic link)
keeps masking personal data.

---

## 1. Where we start

- `App\Support\Digibee\Monitor\LogRedactor` masks two things in one pass:
  secrets (keys read as words — `isSecretKey()` — plus `Basic`/`Bearer`
  schemes and bare JWTs) and personal data (`PERSONAL_KEYS` by key, and
  free-text e-mail/CPF/CNPJ/phone patterns).
- Its callers: the MCP log tools (`App\Mcp\Tools\Digibee\DigibeeLogTool` →
  `LogsTools`, every answer and every saved report), the workstation's
  `php artisan digibee:logs` and its `LogsMcpServer`, the Data Streaming
  capture (`CaptureDigibeeStreamBatch`), and the boards' stored payloads
  (`App\Support\SplitFiscal\ExecutionReading`, used by the sync and by
  `split-fiscal:rederive`).
- Only Split Fiscal has a magic link (`DigibeeBoard::publicLinkSubject()`);
  `ppr/rules/split-fiscal-dashboard.md` says its payloads are redacted before
  they are stored because the link serves them.
- Texts that promise masking: the boards' `privacy_note` (three configs), the
  MCP tools `get_digibee_board` and `get_digibee_board_execution`, the
  `LogsMcpServer` instructions, the `digibee-logs` skill, and
  `ppr/rules/digibee-knowledge-base.md` ("Everything printed is redacted
  first").

## 2. Decisions

1. **Personal data is no longer masked in log reads.** The owner, 2026-12-16:
   "Hoje, todas as leituras de logs da Digibee escondem dados como CPF, CNPJ e
   afins. Isso está inviável para análise agentica ou mesmo humana. Quero
   resolver isso e remover essa limitação."
2. **The boards follow the same rule, except Split Fiscal.** Asked whether the
   boards were included, the owner chose (2026-12-16) "Logs + SVL/VTEX": SVL ⇄
   ERP and VTEX open to Leo accounts only, so they stop masking; Split Fiscal
   keeps masking because its magic link serves what is stored. In code the
   rule is "a shareable board masks personal data" (`DigibeeBoard::shareable()`),
   so a magic link added to another board brings the masking with it.
3. **Credentials stay masked everywhere.** The owner, 2026-12-16: "Continuam
   mascaradas" — they help no analysis and a leak costs a rotation.
4. **What the boards never store stays unstored** (headers, SVL's delivery
   address `I_ZFLTB010`, Split Fiscal's NF-e XML, the RFC's echoed tables).
   Those are storage choices, not masking, and the owner was not asked to
   change them.

## 3. Design

- `LogRedactor` takes `bool $maskPersonalData = false`. Without it, only
  secrets are masked; with it, the personal-data key rule and the four
  free-text patterns run as before. The container builds the default, so
  every log reader gets secrets-only without a change at the call site.
- `ExecutionReading::prepare()` builds `new LogRedactor(maskPersonalData:
  $board->shareable())`.
- Rows already stored keep their masks: the values are gone, so neither a
  rederive nor anything else can bring them back. New SVL/VTEX rows arrive
  unmasked; the old ones age out with the boards' retention (a week, three
  days).
- Saved log reports already on disk stay masked; they are pruned after 10
  days.

## 4. Tests

- `DigibeeMonitorLogsTest`: the default keeps CPF/CNPJ/e-mail/phone and still
  masks every credential; `maskPersonalData: true` masks the personal data as
  before (the existing personal-data cases move under it).
- Board tests: a Split Fiscal sync still masks a CPF; an SVL ⇄ ERP or VTEX
  sync keeps it.
- The MCP log tests that asserted `[cpf]`/`[email]` in answers now assert the
  value and still assert credentials masked.

## 5. Delivery

| phase | content | done when |
|---|---|---|
| 1 (coded) | redactor flag, boards, texts, tests, rules | suite green, merged, pushed |

## 6. Docs to update with the code

- `ppr/rules/digibee-knowledge-base.md` — redaction section.
- `ppr/rules/split-fiscal-dashboard.md` — payloads masked only on a shareable board.
- `ppr/processes/digibee-logs/SKILL.md` — masked-values rules.
- README, if it promises masked logs.

## 7. Out of scope

- Unmasking credentials (§2.3).
- Storing what the boards omit (§2.4).
- Recovering masks in rows and reports already stored (impossible).

## 8. Open questions

none

## 9. Revision history

- **r2, 2026-12-16.** Shipped; moved to `done/`.
- **r1, 2026-12-16.** First draft, with the owner's two answers.
