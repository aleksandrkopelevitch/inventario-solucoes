---
description: "Queued jobs: the UI polls with marker-poll.js, status endpoints stay cheap, one-turn-per-thread jobs need WithoutOverlapping"
paths:
  - "app/Jobs/**"
  - "resources/js/modules/marker-poll.js"
  - "config/queue.php"
---

# Queued jobs and polling

- **UI reflects a queued job's outcome via polling, not broadcasting**
  (`resources/js/modules/websocket.js` was removed as dead code with zero
  consumers). **There is one polling module, `marker-poll.js`, and a new
  screen uses it rather than writing a loop**: render
  `data-ak-poll="{{ $statusUrl }}"` (optionally `-interval`, `-max`,
  `-give-up="texto"`) on a marker INSIDE the slot the endpoint swaps, and the
  module polls while the marker is on the page — one `setTimeout` chain per
  URL, so two jobs on one screen never wait on each other and a slow answer
  never lands after a newer one. It swaps whenever the response carries
  `updatableSlots`, stops when a swap removes the marker, pauses while the tab
  is hidden (no request, no attempt spent; it asks at once on return), and past the ceiling
  shows a **user-visible Toast** (don't poll forever in silence if the queue
  worker is down) and dispatches `ak:poll-gave-up` for a screen with something
  to undo. It replaced four hand-written copies (the three chats and the
  pipeline lifecycle), one of which kept a chat reply waiting behind another
  job's marker on the same screen. Reference job: `App\Jobs\GenerateDocumentationChatReply`. The status endpoint must stay cheap while the job is
  still pending: build/render the actual updatable slot only once the result
  is ready — computing it on every poll tick (every 2–3s, for a job that can
  take minutes) wastes a full query+render cycle on data the client discards.
- **A job representing one turn of a sequential conversation/thread** (one
  reply per prior message, order matters) needs `WithoutOverlapping` keyed by
  the thread/chat id — without it, two rapid submissions to the same thread
  run concurrently and violate the "one pending turn at a time" assumption
  the UI/polling logic makes. Bump `$tries` well above 1 when adding it: each
  blocked overlap is released back to the queue and retried (a wait, not a
  real failure), and a release counts against `$tries`.
