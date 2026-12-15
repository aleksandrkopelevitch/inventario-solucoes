---
description: "The main layout's shells (#main-modal, #toast-container, #side-panel), the sidebar $sections array, Modal and Toast"
paths:
  - "resources/views/components/layouts/**"
  - "resources/js/**/*.js"
  - "routes/web.php"
---

# Global layout (`layout.blade.php`)

The main layout (green sidebar + light canvas, Leo identity) permanently
includes the following shells — **don't recreate them in individual pages**:

- `#alert-modal` — `Modal.loadAlert({...})`
- `#main-modal` — `Modal.loadFromURLAndOpen('main-modal', url)`
- `#toast-container` — `Toast.show(msg)` / `Toast.open({...})`
- `#side-panel` — generic side panel, content via AJAX

Every new GET-accessible page needs an entry in the sidebar nav (the
`$sections` array at the top of the layout) — without it the page is
orphaned, reachable only by typing the URL directly. The `active` key
accepts a string or an array of `routeIs()` patterns; use an array when an
item needs to light up on several routes (e.g. "Soluções" lists
`['solutions.index', 'solutions.show']`, so it stays lit on a solution's detail
page too). A page that gets its own top-level section should LEAVE any borrowed
patterns behind: an item still listing the new section's routes would light two
rail items at once.

An item an account may not open declares the ability it needs (`can`) and the
model that ability belongs to (`canModel`, defaulting to `Notebook`) — the rail
hides what would answer 403 rather than offering it. **The check runs ONCE, in
the `$sections` block**, because the desktop rail and the mobile drawer are two
loops over the same array: it used to live in both, each hard-coding `Notebook`,
so an entry gated by a policy of its own was correctly hidden in one and offered
to everybody in the other. `NotebookPolicy::viewAny` says yes to every `Viewer`,
which is why that stayed invisible while the knowledge-base settings were the
only gated entry.

> The dynamic `#dashboard-bg` (gradient/photo by user preference) from the
> akop-pro reference project was **removed** when applying the Leo identity
> — don't reintroduce it. The code behind it (`ProfileController`'s
> customization panel, `BackgroundPhoto`, `BackgroundTheme`) was deleted on
> 2026-08-07.

## Modal

```js
// Simple alert (uses #alert-modal)
Modal.loadAlert({ title: 'Atenção', content: 'Mensagem', type: 'warning' })

// AJAX content (uses #main-modal)
Modal.loadFromURLAndOpen('main-modal', '/url')
// Endpoint returns: { "content": "<html>" }
```

Buttons with `data-close` inside any `<dialog>` close automatically.

## Toast

```js
Toast.show('Salvo.')                   // success by default
Toast.show('Atenção.', 'warning')
Toast.open({ title: 'T', content: 'C', type: 'error' })
```

Toast and `Modal.loadAlert` render `title`/`content` as TEXT (`textContent`),
never markup — messages carry names people typed, and as `innerHTML` that was a
stored XSS. Don't put HTML in a message; it will show as literal tags.
