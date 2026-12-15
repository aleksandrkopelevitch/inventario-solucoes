---
description: "Outbound HTTP: explicit timeouts, one macro client per API, the two macro traps, never retrying a write that may have landed"
paths:
  - "app/Providers/AppServiceProvider.php"
  - "config/services.php"
  - "app/Support/Gitbook/**"
  - "app/Support/Http/**"
  - "app/Support/Digibee/Monitor/DigibeeMonitorClient.php"
  - "app/Actions/Digibee/SyncDigibeeDocs.php"
---

# HTTP clients

- Always set explicit timeouts — never leave them at default:

```php
Http::timeout(30)->connectTimeout(5)->get($url);
```

- Create service-specific macro clients for external APIs. All of them are
  registered in `AppServiceProvider::boot()` — `Http::gitbook()`,
  `Http::gitbookAsset()` and `Http::digibeeDocs()`. `gitbook` is the plainest
  precedent to copy:

```php
// AppServiceProvider
Http::macro('gitbook', fn () => Http::baseUrl((string) config('services.gitbook.url'))
    ->withToken((string) config('services.gitbook.token'))
    ->timeout((int) config('services.gitbook.timeout'))
    ->connectTimeout(5)
    ->acceptJson());

// Usage
Http::gitbook()->get('/spaces/' . $id . '/content/pages');
```

  Note the LLM calls are not here: every AI feature (the documentation
  assistant and its UML drafts) goes through the `laravel/ai` package, keyed
  off `config/services.php` (`services.documentation_ai.*` and friends), never
  through `Http::`. The call itself is `DocumentationAgent::ask()`, which also
  states how much the model thinks, since that default changes with the model.

Two traps live in that macro, both found the hard way on the first real import:

- **`retry(..., throw: false)` is load-bearing, not a preference.** `retry()`
  otherwise throws a raw `RequestException` the instant a response fails, which
  jumps straight over the client's own `$response->failed()` check — and with it
  every operator-facing message the domain exception authors. Adding a retry to
  an existing client silently changes its error contract; a test asserting the
  authored message is what catches it.
- **A `Http::macro()` closure is REBOUND to the PendingRequest.**
  `Macroable::__call` does `$macro->bindTo($this, static::class)`, so `self::` /
  `static::` inside the closure resolve to `Illuminate\Http\Client\PendingRequest`
  — `self::isTransient($e)` dies with `Method PendingRequest::isTransient does
  not exist`, pointing at a line that looks perfectly correct. Put shared logic
  in its own class and call it by an imported name (`TransientHttpFailure::
  matches()`); `use` statements are resolved at compile time and are immune.

And one trap in what gets retried at all: **a write that must not happen twice
is not retried on a timeout or a 5xx.** The far side may already have done it —
a Digibee pipeline create whose answer was lost made the pipeline, and a second
POST made an undeletable twin. Retry such a write only for what provably never
landed (no DNS, no connection, a CONNECT timeout, a 429/503), and give a queued
job doing it `maxExceptions = 1` and `failOnTimeout`. (The client that taught
this, the Digibee design API's, left with the Especialista on 2026-12-03; the
rule is for the next one.)
