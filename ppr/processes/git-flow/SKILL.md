---
name: git-flow
description: "How a finished change ships here: a branch from main, one commit, a local --no-ff merge, a push of main; a human runs the deploy. Use when a change is done (tests green, build clean), or when asked to commit, merge, push or open a pull request."
---

# Git flow

1. Start from an up-to-date `main` and create a branch: `feat/…`, `fix/…`,
   `perf/…`, `docs/…`, `chore/…`.
2. Make ONE commit on it. Subject in English, imperative, under 72
   characters; the body says why.
3. Merge it into `main` locally: `git merge --no-ff <branch>`. Subject:
   `Merge <branch>: <summary>`; the body repeats the commit's body.
4. `git push origin main`. This is standing authorization — on 2026-12-09,
   asked "quer que eu faça branch, merge e push?", the owner answered "Sim,
   Sempre". Do it as the last step of every finished change, without asking,
   and report it.
5. Do NOT deploy. The owner runs `envoy run deploy`, which deploys whatever
   `origin/main` holds (`git pull`) — an unpushed merge deploys nothing, which
   is how an old commit once shipped.

There are no pull requests in this project ("Não precisa de PR", 2026-11-17).

The owner's shell defines `comm` as a function that runs `git add -A` and a
commit. Never call `comm` expecting the coreutils tool; use `/usr/bin/comm`.
