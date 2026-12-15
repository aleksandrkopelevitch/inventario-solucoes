---
description: "UML diagrams in a page ({% uml %}): placement, drawing, animation, the validator, fullscreen"
paths:
  - "app/Support/Documentation/UmlDiagram.php"
  - "resources/js/modules/docs-uml.js"
  - "resources/js/modules/docs-tools/uml.js"
  - "app/Mcp/Tools/GetCodeDocumentationGuide.php"
  - "app/Http/Controllers/NotebookPageUmlController.php"
  - "app/Http/Requests/CheckPageUmlRequest.php"
  - "app/Http/Requests/DraftPageUmlRequest.php"
  - "app/Services/Documentation/UmlDraftService.php"
  - "app/Services/Documentation/UmlDraftPromptBuilder.php"
  - "app/Exceptions/UmlDraftFailed.php"
  - "tests/Feature/DocumentationUmlDraftTest.php"
  - "resources/data/mcp/code-documentation-guide.md"
  - "tests/Feature/DocumentationUmlTest.php"
  - "tests/Feature/DocumentationScenesRetiredTest.php"
  - "database/migrations/2026_12_03_142430_convert_documentation_scenes_to_markdown.php"
---

### UML diagrams in a page — the author places, the code draws (since 2026-11-24)

`{% uml type="…" title="…" %}` + a JSON body + `{% enduml %}` is a construct
of the dialect of our own: a UML diagram drawn INTO a page, in UML
notation (the conceptdraw design elements the user handed over as the
reference: lifelines with actor/boundary/control/entity heads, filled vs open
arrowheads, dashed returns, `alt`/`loop` frames with the pentagon tag, class
boxes with compartments, the hollow triangle, the diamonds, the folded note).
Eight types (`UmlDiagram::TYPES`): `sequence` and seven structural ones that
share one grid layout. It lives in the page's text, has no record of its own,
and cannot be moved by anybody — it is redrawn from the text. (It replaced the
catalog's topology drawings, removed on 2026-11-27.)

**It exists so a model can write architecture documentation through the MCP
server** (`get_code_documentation_guide` → `create_page`), and Mermaid was the
thing to replace: this app never rendered it, so every "diagram" a model wrote
arrived as a grey code block.

The split — a model or an author picks the content, the browser draws — came
from the animated scenes (retired 2026-12-03, see the end of this file), with
ONE difference:

- **The author decides what and WHERE.** For a sequence the order IS the
  layout (participants are columns in the order given, messages rows); for a
  structural diagram each element names its grid cell, `at: [col, row]`. A
  class diagram's layout is part of what it says — the parent above its
  children, the whole beside its parts — so it is the author's, not an
  auto-layout's guess. The author sends a coordinate, but only a CELL.
- **`docs-uml.js` decides HOW**: every size from measured text, every shape,
  dash and arrowhead, edge clipping at each outline, label placement off the
  line. A model asked for SVG varies per call and hands the page markup that
  could carry a script.

Five things that are easy to undo:

- **`UmlDiagram::parse()` is the ONE validator**, and both doors use it:
  `GitbookRenderer::renderUml()` (a valid diagram → the figure; an invalid one
  → `.ak-uml-error` listing EVERY reason, never silence — a figure that
  vanished would read as an unfinished page) and the MCP write tools through
  `GitbookRenderer::problems()`, which refuse the body with the same sentences.
  Paths in those sentences are JSON paths counted from 1
  (`messages[3].else[1].messages[2]`), because that is what the author has to
  find.
- **Layout mistakes are REFUSED, not drawn**: two elements in one cell, a group
  (`package`/`boundary`/`node`/`frame`) whose bounding box swallows an element
  that is not its member, two groups that half-overlap. A group is drawn as the
  box around its members' cells, so each of those would draw a lie.
- **The author's JSON is stored VERBATIM.** `docs-markdown.js` carries the body
  as `source` and writes it back untouched, so opening a page and saving it never
  reformats somebody's diagram. The reader is handed the NORMALIZED diagram
  (`data-ak-uml`); the editor's preview hands `mountUml()` the raw JSON, which is
  why `docs-uml.js` normalizes too (`normalize()`: defaults, and a fragment's
  `label`/`messages`/`else` into `operands`). Forget that and a fragment the
  author just typed draws nothing in the editor while the page renders it fine.
- **Diagrams are validated on WRITE, but only the ones that changed.**
  `problems($new, $previous)` skips a block present byte-for-byte in the stored
  body, so a model editing one paragraph is never refused over a hand-made
  figure it did not touch. A NEW `{% scene %}` is refused by name, pointing at
  `{% uml %}` — `figureBlocks()` still recognises the retired notation for that
  one purpose.
- **Dropping a diagram is a loss to confirm.** `update_page`'s guard names it
  `uml:{title}` (its type when untitled), beside `file:{…}` and
  `shrink:N%`. The Assiste IA freezes the block whole (`BlockVault`, "diagrama
  UML").

**Three things the first review found (2026-11-24), each fixed and each easy to undo:**

- **Every figure owns its gradients.** The ids are `ak-uml-{n}-fill/-head/-note`,
  and the rules that paint with them are scoped to the figure's `<svg id>`
  (`figureStyle()`). With one shared `uml-fill`, every `url(#uml-fill)` on the
  page resolved to the FIRST declaration, and when that figure sat in a hidden
  tab Chrome painted every other diagram's boxes with no fill — verified in
  headless Chrome before and after. Never move those three rules back into the
  shared, unscoped part of the style.
- **A relation drawn through another element is refused on write, drawn on
  read.** `UmlDiagram::$warnings` (judged in grid units, on a cell's 0.4 core
  only, because it refuses a write and a false alarm costs more than a miss)
  joins `problems()` for MCP writes; the reader never turns a stored diagram
  into an error box over it. The editor's preview, which knows every box's real
  size, reports the exact crossings (`renderUml().warnings`) under the block.
  The first EndoFlow documentation shipped two such crossings that a node-side
  PNG render (approximate text widths) did not show — check a layout with the
  browser's own metrics, not with `sharp`.
- **Edge names slide along their line** until they land on neither a box nor
  another label (end labels — multiplicity, role — are placed first and never
  move). With no free spot the name keeps the middle.
- **A preview that cannot be drawn throws**, and the editor's block prints the
  message: no participants/elements, or anything that produced a non-finite
  size or a `NaN`. Messages, notes and refs pointing at unknown participants
  are skipped, so a half-typed JSON still previews what it can.
- **Two diagrams with the same label are two loss items** (`uml:{label}#2`):
  deduplicated, dropping one of a pair passed unconfirmed.

**The second review (2026-11-25) closed the rest of the reference palette and two
ways of being surprised:**

- **The editor asks the server.** The preview draws leniently (an element with
  no `at`, an unknown kind, two elements in one cell), so the "Diagrama UML"
  block POSTs its JSON to `notebooks.pages.uml` (NotebookPageUmlController,
  CheckPageUmlRequest, `update` on the caderno) 700 ms after the author stops
  typing and prints the problems the page would show. Only the last question's
  answer is used. Keep it the ONE validator: never mirror UmlDiagram in JS.
- **A figure inside a `{% hint %}` is refused on write.** The reader draws it
  (a hint's body goes through renderLines()), but the editor's hint is inline
  text, so the author sees raw JSON there. Tested 2026-11-25: saving and typing
  in such a hint preserve the block, so nothing stored is damaged — the refusal
  only stops new ones.
- **Every element draws its `stereotype`** (note, actor, usecase, lollipop and
  decision used to accept and drop it).
- **The palette now has** `gate` (a message end on the frame, a small square)
  and `state` (a state invariant on one lifeline, a continuation over several)
  in sequences; `port`, `nary`, `text`, `divider`, `template` (class, abstract,
  interface only) and the `callout` relation in grids; and `from_role`/`to_role`
  beside the multiplicity, on the other side of the line.

**A flowchart IS the activity diagram** (asked for on 2026-12-10 as if it were
missing): steps are `action`, the question is a `decision`'s `name`, each exit's
guard is its relation's `label`, and a loop goes straight back to the step or
the decision it left: the two relations of that pair are drawn side by side.
(A second, unnamed `decision` as the merge was taught for a day, while the pair
still landed on one line; readers took it for a second question.) The editor's type picker says "(fluxograma)" beside it for that
reason. What a flowchart had and the palette did not was the schedule, so
`time` (an accept time event action) joined it: an hourglass with the time
expression under it. Two things about how it is drawn:

- **Relations aim at the SYMBOL, not the box** (`centre()`, shared with the
  lollipop): the box also holds the name below, and its middle would slant
  every line. For the same reason the hourglass, not the box, sits on the
  row's middle line; the name hangs into the gap under it.
- **A line leaving downward starts under the name**, or it would cross it.
- **A decision is the one tinted shape** (`.uml-choice`, violet, its gradient
  `ak-uml-{n}-choice` scoped to the figure like the others): a flow's
  questions stand out from its steps.
- **An `action` may be bound** (`BINDABLE_KINDS`, since 2026-12-10) to the
  solution that PERFORMS the step, and wears its logo. Its flows count as calls
  like any other bound element's — a flow from one system's step to another's
  is a hand-off. The badge's frame is 1 px (it was 3): thumbnails carry their
  own margin, and the frame ate a quarter of the logo.
- **A decision's question sits centred OVER the diamond**, wrapped at
  `DECISION_LABEL` px, and joins `taken` so a guard label avoids it. It used to
  start at the diamond's right corner, and "Possui saldo suficiente?" ran
  under the next box of the row.
- **Two relations of one pair in opposite directions are two lines.** The
  fan-out's normal is taken from the edge's own direction, so the offset flips
  with it; before that, a→b and b→a (a flowchart's "back to the previous step")
  landed on one line and read as a single double-headed arrow.

**An element may be BOUND to a catalog solution** (`"solution": "<slug>"`,
since 2026-11-26): that is where the solution pages' "Relacionamentos" and the
`/map` arrows come from. `parse()` checks only the shape (a slug, on a
`BINDABLE_KINDS` element or a group) and stays free of the database; whether
the slug exists, and what the diagram then says about who calls whom, is
`ppr/rules/solution-relationships.md`. The figure carries
`id="uml-figure-{n}"` (document order, counted by the renderer) so a
relationship's evidence can link straight to it.

**Inline it is a picture; fullscreen is the way to read a big one.** The SVG
shrinks to the column but never below 60% of its natural width (the stage
scrolls past that — labels stop being legible). The figure carries
`.ak-uml-toggle` buttons ("Tela cheia", and inside it "Tamanho real" /
"Ajustar à tela"): native `requestFullscreen()` on the stage where the browser
allows it on an element, a fixed `is-expanded` overlay where it does not
(iPhone Safari, headless Chrome — which is how the overlay path was verified).
The stage is NOT positioned inline, so the buttons sit on the figure's corner
and never scroll away with a wide diagram; in fullscreen the stage is fixed and
they sit on the screen's corner. Fit vs 1:1 uses `margin: auto` on the SVG, not
`justify-content: center`, which makes the left edge of an overflowing diagram
unreachable.

**In the editor the JSON is out of sight (since 2026-11-27).** The "Diagrama
UML" block shows its type, its title and the diagram; the JSON opens in
`#main-modal` from a "Código" `.ak-uml-toggle` beside "Tela cheia" (hidden in
fullscreen), via `mountUml(stage, diagram, {onCode})` — the reader passes no
`onCode` and gets no such button. Typing there edits the block as the inline
field did (data, `dispatchChange()`, the preview redrawing behind the dialog),
and the status line is mirrored under the field. Two things that are easy to
break:

- **The click that opens it is what makes the typing an edit.** The dialog is
  outside `[data-ak-docs-editor]`, so docs-editor.js's `userEdited` never sees
  its keystrokes; the trusted click on "Código" (a button inside the editor
  that is not text) is what arms autosave. A synthetic `.click()` does not, so
  a browser test must click through CDP `Input.dispatchMouseEvent`.
- **A diagram that cannot be drawn keeps a door to its code**
  (`.ak-uml-tool__code`, "Abrir o código do diagrama"): the toggles go with the
  picture, and the JSON is the only way to fix it.

**A bound element wears its solution's logo** as a 24 px badge centred on its
top-left corner (a package group's tab, a `node`'s box under the 3D top). A
group's left-anchored label moves past it. The logos are catalog state, so they
are NOT in the parse: `renderUml()` writes only the slugs
(`data-ak-uml-bound`), and `GitbookRenderer::resolveUmlLogos()` swaps them,
per render and in one query, for `data-ak-uml-logos` (`{slug: url}`, the
`PublicImage` thumbnail). Put them inside the parse and a changed logo waits 30
days for the cache. The editor's check answers the same map (`logos`) and the
block redraws once with it. A slug with no logo, or no solution, draws no badge.

**"Gerar com IA" (since 2026-11-27) — a model proposes the block's JSON.**
Spec: `ppr/progress/done/uml-ai-generation.md`. The block's row (instruction +
button) POSTs to `notebooks.pages.uml.draft`; `UmlDraftService` asks the
documentation model (`services.documentation_ai`, `uml_timeout`) and answers
`{source, problems, warnings, logos}`. It writes nothing: the block replaces
its JSON (keeping the old one for "Desfazer") and the editor saves. Five
things that are easy to undo:

- **The syntax is §5 of the MCP guide, sliced at runtime**
  (`UmlDraftPromptBuilder::guideSection()`, `## 5.` to `## 6.`), so the in-app
  model and an MCP client are taught from the one text the tests check. It
  throws if the section is not found; renumber the guide and the test says so.
- **Synchronous, one repair round.** The repair is fed the
  validator's problems, the crossings (`warnings`) and the unknown slugs, and
  is SKIPPED once the first call used half of `uml_timeout`: a second call past
  that risks the proxy cutting the request with nothing to show.
- **A draft still wrong after the repair is RETURNED with its problems**, not
  thrown: a few KB of mostly right JSON beats a retry. 422
  (`UmlDraftFailed`) only when there is nothing to show — no JSON, the model's
  `{"error"}`, a provider that hung, an empty page with no instruction.
- **The type is the author's.** The model returns the body only; an echoed
  `type`/`title` is dropped. With something typed AND a diagram of the
  author's own in the block, the request sends that JSON as the thing to
  change; with nothing typed, regenerating asks first.
- **The row, its note and the status line are `data-mutation-free`.** They
  repaint for reasons that are not edits ("Gerando…", a check answering); a
  failed generation left the page "Não salvo" until they were.

The catalog goes in WHOLE (`slug — name`) or not at all past
`uml_max_catalog`, the assistant's page-catalog rule. Assiste IA asks for
diagrams through this same service (`AssistantDiagramRequests`, see
`ppr/rules/documentation-assistant.md`); it is never taught the JSON. That
is why the prompt builder turns every MARKER in the page (`[[SECRET-x]]`,
`[[BLOCK-n]]`) into a plain word: a marker copied into a label would be
"restored" inside the JSON and break it.

**The guide teaches only what the validator accepts.** The playbook and the
syntax a model reads live in `resources/data/mcp/code-documentation-guide.md`
(served by `get_code_documentation_guide`, pointed at from `initialize`), and
`DocumentationUmlTest` parses its JSON examples — a guide whose
example the server refuses teaches a model to fail.

Checking a layout change without the app: `renderUml(diagram, measurer())`
is pure (it returns the SVG and its size; outside a browser `measurer()`
approximates widths), so a node script can render it and `sharp` (a dev
dependency) can turn it into a PNG to look at.

**It builds itself once as it comes into view (since 2026-12-03).** Every
piece of the SVG is a `<g class="ua ua-{n}">`, n its BEAT in reading order: a
sequence's participants at 0, then each item of the conversation (a fragment's
frame just before its first message, an activation with the message that
opened it, a created participant with its `create`); a grid's frames at 0, its
elements row by row on odd beats, each relation on the even beat right after
the later of its two ends. `motionStyle()` writes one delay rule per beat,
scoped to the figure's `<svg id>` like its gradients. Four things that are easy
to undo:

- **Nothing moves without `.is-playing` on the SVG.** The still picture is the
  default — the editor's preview (it repaints on every keystroke, so it never
  autoplays), reduced motion and print all get it. The reader's `init()` passes
  `autoplay`: the pieces wait hidden (`.is-waiting`) until an
  IntersectionObserver sees ANY of the stage — no margin, no ratio: the first
  build used a -15% bottom margin, and a small diagram at the end of a short
  page never got past it, so it stayed invisible — then play — after `document.fonts.ready`,
  whose repaint would otherwise cut the play short.
- **Under five seconds, whatever the size.** The step shrinks so the last beat
  lands by `MOTION.total` (4 s, plus a 0.5 s rise): that is what lets it start
  on its own with no pause button (WCAG 2.2.2 asks for one past five seconds).
  Lengthen it and the pause button comes back as a requirement.
- **A fade and a short rise, nothing louder — except the activation bars,
  which GROW** (`<g class="ub ub-{k}">`, `scaleY` from its top edge,
  `transform-box: fill-box`): from the message that opened the bar until the
  one that closes it has landed, so the bar reads as time passing on that
  lifeline. A bar nobody returns from stops at the beat its lifeline was last
  used (`lastBeat`), as its drawing stops at `lastSeen`. A diagram is read, not watched.
  "Reproduzir animação" (`.ak-uml-toggle--play`, in the top row beside "Tela
  cheia" — never the bottom corner, where the `<figcaption>` is — hidden under
  reduced motion) plays it again; a repaint mid-play starts it over.
- **Only wrap with a NEW `<g>`.** A CSS transform on an element replaces its
  `transform` attribute, so putting `.ua` on something that is already
  translated would move it.

**Why there is one figure, not two.** Until 2026-12-03 a page could also hold
animated SCENES (`{% scene %}`: "Fluxo em etapas", "Antes → depois", "Árvore",
"Comparação lado a lado", "Linha do tempo") — a second engine (~1,400 lines of
drawing, five IRs, its own AI draft endpoint, editor tool and icon catalogue)
doing a job the diagram already did. Only the UML stayed, and took the
animation. The migration
`2026_12_03_142430_convert_documentation_scenes_to_markdown` turned every stored
scene into the Markdown its no-JS text already was (a numbered list, a nested
list, a list, a table) — in the pages, in Assiste IA drafts still waiting for
review, and in the before/after of MCP writes (what "Reverter" puts back) —
and the renderer and the editor no longer know the
notation: a leftover prints as raw text. Do not bring a second figure engine
back for a shape the UML palette can express (`activity` for steps, `package`
for a hierarchy); a table or a list is the answer for the rest.
