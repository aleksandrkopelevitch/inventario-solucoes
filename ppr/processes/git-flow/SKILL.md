---
name: git-flow
description: "How a finished change ships here: a branch from main, the rules and specs it touched brought up to date, the whole test suite green, one commit, a local --no-ff merge, a push of main; a human runs the deploy. Use when a change is done (build clean), or when asked to commit, merge, push or open a pull request."
---

# Git flow

1. Start from an up-to-date `main` and create a branch: `feat/…`, `fix/…`,
   `perf/…`, `docs/…`, `chore/…`.
2. Before committing, look at what the change taught or broke, so the guidance
   ships in the same commit as the code it describes:
   - a rule whose `paths` cover a file you changed, and that the change now
     contradicts → correct the rule. Claude Code and Antigravity have it in
     context if they read the file; a file you CREATED loads no rule, so look
     its folder up in the map, as Codex always does;
   - a trap, an incident or a decision of the owner that came up during the
     work and that the code cannot say → add it to the rule covering those
     files (or a new rule, per `maintain-ppr`), dated, and for a decision in
     the owner's own words;
   - something the code, or a comment beside it, can say → that comment, not
     a rule;
   - a spec in `ppr/progress/` that this change advances → its Status line.

   If anything under `ppr/` or `AGENTS.md` changed, run the PPR sync and
   check (`maintain-ppr`). Nothing to update is a fine outcome; say so.
3. Run the whole suite, `composer test` — not a filtered run. Nothing else
   runs it: there is no CI and the deploy runs no tests, so this is the only
   place `PprStructureTest` catches a forgotten PPR sync, and the only place
   a change meets the tests of the code it did not mean to touch. Commit
   only when it is green; if a failure predates the change, say which.
4. Make ONE commit on it. Subject in English, imperative, under 72
   characters; the body says why.
5. Merge it into `main` locally: `git merge --no-ff <branch>`. Subject:
   `Merge <branch>: <summary>`; the body repeats the commit's body.
6. `git push origin main`. This is standing authorization — on 2026-12-09,
   asked "quer que eu faça branch, merge e push?", the owner answered "Sim,
   Sempre". Do it as the last step of every finished change, without asking,
   and report it.
7. Do NOT deploy. The owner runs `envoy run deploy`, which deploys whatever
   `origin/main` holds (`git pull`) — an unpushed merge deploys nothing, which
   is how an old commit once shipped.

There are no pull requests in this project ("Não precisa de PR", 2026-11-17).

The owner's shell defines `comm` as a function that runs `git add -A` and a
commit. Never call `comm` expecting the coreutils tool; use `/usr/bin/comm`.
