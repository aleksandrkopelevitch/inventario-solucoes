---
name: write-spec
description: "Opening and keeping a spec: a piece of work with an end, written down in ppr/progress/ from template.md, with a Status line that says what is left and a history of revisions. Use before any change to the repository, however small, when no spec covers it yet; to carry on work someone else started; or when asked to write, revise or report on a spec."
---

# Write a spec

Every change gets a spec before its first edit, a one-line fix included.
The spec, not the session, says where the work stands: an agent that starts
with no memory of the last one reads it and carries on. A small change keeps
a small spec: the Status line, the paragraph, one row in Delivery, and
`none` under the sections it has nothing for.

0. Look in `ppr/progress/` first. If a spec already covers this work, it is
   the one to keep: read its Status and continue from there.
1. Copy `template.md` (beside this file) to `ppr/progress/<name>.md`, the name
   in kebab-case. English, like everything not shown on screen; a PT-BR label
   the user sees is quoted verbatim.
2. Fill §1 from what you READ, not from memory: the files, screens and rules
   that exist today, cited. A plan built on a remembered codebase is the
   first thing a review takes apart.
3. Keep the Status line true. It is the line a status question reads first,
   and the map shows its first word: `draft`, `in progress`, `on hold`,
   `implemented` or `done` (the check refuses anything else). After the word
   say what is left and what comes next, so nobody has to open the rest to
   answer "where is this?".
4. Every revision bumps the number and the date on the Status line and adds
   an entry at the TOP of the revision history: what changed and why. A
   decision of the owner goes into Decisions with its date and their own
   words; it settles the open question it answers, which leaves that list.
5. When a phase ships, mark it in the Delivery table (`1a (coded)`), in the
   same commit as the code (`git-flow`, step 2). Update the Status as each
   phase starts and ends, not only at the close: a session can stop at any
   point, and the next agent knows only what the spec says.
6. Run the sync (`maintain-ppr`), so the map lists the spec under open work.

A paused spec is `on hold` and stays where it is. A finished one follows
`finish-spec`: every phase shipped and nothing left in Open questions. A
spec whose work fits in one change is finished in that same commit.
