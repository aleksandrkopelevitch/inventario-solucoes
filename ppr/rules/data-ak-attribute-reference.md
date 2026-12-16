---
description: "data-ak-* hooks: the prefix, THE module for each behaviour, and where a hook is documented (its own module)"
paths:
  - "resources/js/modules/**"
  - "resources/views/**"
---

## data-ak-* hooks

All JS hooks use the `data-ak-*` prefix. Internal slots (`data-spinner`,
`data-label`, `data-content`) are private to their component and exempt. A few
hooks are CLASSES, because their markup is built by Editor.js or by JS and there
is no Blade to hang an attribute on: `.ak-cards`, `.ak-hint`, `.ak-tabs`,
`.ak-link-actions` and `.ak-secret-mark` (Editor.js's sanitizer whitelists
classes, not attributes).

### A hook is documented in its module

What a hook does, and the traps around it, live in the header comment of the
module that reads it — the one home, kept beside the code that would have to
change. There is no table of every hook any more: it was a second copy of
those comments (24 KB that every front-end task opened). To find
the module behind a hook, or whether a behaviour already has one:

```bash
grep -rn "data-ak-copy" resources/js/modules         # who reads this hook
grep -rhoE "data-ak-[a-z-]+" resources/views | sort -u   # every hook in use
```

A module whose hooks appear in no view is dead (`ppr/rules/js-modules-and-ajax.md`).

### THE module for each behaviour — reuse it

What the code cannot tell you is which of two ways is the house's. This table
names the module and its root hook only: the screens that use a module and the
hooks it grows are found by `grep` and documented in the module's header
comment, so a new use or a new hook changes the module, never this file.

| behaviour | root hook | module |
|---|---|---|
| copy a value to the clipboard | `data-ak-copy` | `copy-field.js` — THE copy button. `docs-share.js` carried a second copy and was removed on 2026-11-02 |
| popover, menu or dropdown; Esc and outside click | `data-ak-toggle` | `toggle.js` — every popover goes through it; no module opens or closes its own |
| an AJAX submit from a click | `data-ak-ajax` | `ajax-post.js` |
| a link whose page swaps its slots in place, history kept | `data-ak-slot-link` | `slot-link.js` |
| a queued job's screen waiting for the result | `data-ak-poll` | `marker-poll.js` (`ppr/rules/queued-jobs-and-polling.md`) |
| editing one datum in place | `data-ak-inline-edit` | `inline-edit.js` (`ppr/rules/inline-edit-pattern.md`) |
| filters and search-as-you-type | `data-ak-filters`, `data-ak-search` | `execute-filters.js`, `execute-search.js` |
| the side panel, floating or docked | `data-ak-panel-open` | `side-panel.js` (`ppr/rules/side-panel.md`) |
| a button the SERVER says to wait on | `data-ak-cooldown-until` | `cooldown.js` — mirrors the server's refusal, never the only guard |
| filtering a list of cadernos | `data-ak-docs-switcher` | `docs-switcher.js` |
| multi-select with autocomplete | `data-ak-chips` | `chips.js` |
| tabs | `data-ak-tabs` | `tabs.js`; a documentation `{% tabs %}` group adds `docs-tabs.js` |
