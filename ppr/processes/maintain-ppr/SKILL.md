---
name: maintain-ppr
description: "Keeping the PPR structure right: where a new rule, process or spec goes, and regenerating the map and every agent's files. Use when adding, renaming or changing anything under ppr/ or in AGENTS.md, or when the PPR check (PprStructureTest) fails."
---

# Maintain PPR

## Which kind is it?

- It is already said by the code, or could be said in a comment beside it
  (what a function does, which hooks a module reads) → not a rule: a comment
  in that file. A rule pays for every read and can drift from the code it copies.
- It describes how the code IS in a way the code cannot say — the why, a trap,
  a decision, which of two ways is the house's — and touching certain files
  should bring it up → a rule, `ppr/rules/<name>.md`, with a `description` (one line, the
  trigger) and `paths` (globs that resolve today). A rule with no `paths` is
  refused: Claude Code would load it into every session. Give a glob a "/"
  (`**/*.php`, `app/*.php`) unless it names one file at the root: agents
  disagree on what a glob without one matches, and the check says when.
  Claude Code loads a rule when a covered file is READ, never when one is
  created (tested 2026-12-15 with a canary rule): a rule about making a new
  file of a kind reaches a session that looked at the folder first, which
  sessions usually do, but not one that writes blind.
- A rule lists no uses of what it describes (the screens that call a
  module, the files that follow a pattern): `grep` finds them, and a list
  invites every new use to add itself — four of five sessions did, on the
  first trim of `data-ak-attribute-reference.md` (2026-12-15).
- It describes how we DO something that repeats → a process,
  `ppr/processes/<name>/SKILL.md`, with `name` (equal to the folder) and a
  `description` that says what it does AND when to use it. Every agent
  reads it, so it stays agnostic: only the Agent Skills frontmatter keys
  (`name`, `description`, `license`, `compatibility`, `metadata`,
  `allowed-tools`), and none of the syntax one harness expands and the others
  read literally — Claude Code's argument placeholder, its `CLAUDE_` variables
  and its inline shell commands; the list is in the tool's `SPEC.md` (§3),
  not here, because Claude Code would expand it in this very file. Describe the request in words instead: when a skill is invoked by name
  with text after it, Claude Code appends that text by itself. The check
  refuses both.
- It only makes sense in one agent (it needs that harness's subagents, hooks
  or argument syntax) or only to one person → not in this repository. It
  goes in that agent's own user folder (for Claude Code, `~/.claude/skills`)
  or in a plugin, which is where every personal skill already lives.
- It is one piece of work with an end → a spec, `ppr/progress/<name>.md`,
  opened from `write-spec`'s template, whose first lines carry a `Status:` line starting with `draft`,
  `in progress`, `on hold`, `implemented` or `done`; what follows the word
  says what is left (`**implemented (phases 0–3); open: …**`). A spec the
  owner paused is `on hold`: it stays in `ppr/progress/` and in the map, so
  nobody takes it for work under way. Finished specs follow
  `finish-spec`, and the check refuses a `done` spec left outside `done/`.
- It applies everywhere, always → a short line in `AGENTS.md`. Every byte
  there is paid by every session of every agent, and Codex reads only the
  first 32 KiB of it.

## After any change

Run the sync: the `command` in `ppr/config.json` followed by `sync` — the
[ppr](https://github.com/ale-kop/ppr) tool (`@alekop/ppr` on npm), pinned to a
version. With `PPR_BIN`
set to a clone's `bin/ppr.js`, `node "$PPR_BIN" sync` does the same without
the network. It rewrites the map in `AGENTS.md`, the Antigravity copies in
`.agents/rules/`, and repairs the links (`.claude/rules`, `.claude/skills`,
`.agents/skills`). Then the same command with `check` must pass;
`tests/Unit/PprStructureTest.php` runs it in the suite. Never edit a generated
file: it says so at the top, and the next sync overwrites it. To move to a new
version of the tool, change the version in `command`, sync, and commit what
changed.

A rule longer than Antigravity loads (12,000 characters) is generated for it
as a pointer to the canonical file instead of a copy: Antigravity truncates a
longer file silently.

## Which agent reads what

| agent | entry | rules | processes |
|---|---|---|---|
| Claude Code | `CLAUDE.md` → `@AGENTS.md` | `.claude/rules` → `ppr/rules`, by `paths` | `.claude/skills` → `ppr/processes` |
| Codex | `AGENTS.md` | the map in `AGENTS.md` | `.agents/skills` → `ppr/processes` |
| Antigravity | `AGENTS.md` | `.agents/rules/` (generated, `trigger: glob`) | `.agents/skills` → `ppr/processes` |

To add an agent, add its rule target to `ppr/config.json` (`rule_targets`) or
its skills folder to `links`, run the sync, and commit what it generated.
