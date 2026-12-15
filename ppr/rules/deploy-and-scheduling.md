---
description: "Deploy and production: root stays out of the app's folder, scheduled commands run as www-data, the server's crontab"
paths:
  - "Envoy.blade.php"
  - "artisan"
  - "bootstrap/refuse-root.php"
  - "routes/console.php"
  - "tests/Feature/DeployScriptTest.php"
  - "tests/Unit/RefuseRootTest.php"
---

# Deploy and scheduling

## Scheduled commands run as www-data

- **In production a scheduled command runs as `www-data`**, from www-data's
  crontab (`schedule:run` every minute), like php-fpm and the queue workers.
  It ran from root's until 2026-11-02. The Digibee docs sync then left its
  mirror as `0700 root:root`, a directory the app could not even enter, and the
  local disk's `throw => false` turns a blocked write into silence. Anything a
  new scheduled command must have ready before a reader asks (an index, a
  cache) belongs BOTH in the schedule and after `up` in the deploy, like
  `documentation:search-warm`. A cache TTL counts from the write, not from the
  last read, so "it is read every day" does not keep it alive.

## Deploy — root stays out of the app's folder

`Envoy.blade.php` connects as root, and www-data can write the whole app
folder, so anything root runs, reads as configuration or writes there would
hand a break-in to the app the machine at the next deploy (README § Deploy).
`tests/Feature/DeployScriptTest.php` refuses a script that breaks these:

- Every command in a task that `cd`s into the folder goes through `$asApp`
  (git — `diff` and `rev-parse` included — Composer, npm, `cat`, `ls`, `test`)
  or `$artisan` (every artisan call), both sides of an `a && b` included. A
  redirect is opened by root's shell, so a write is
  `{{ $asApp }} sh -c '... > file'`.
- `pull` and `rollback` run `$handOver` right after the `cd`, before `down`:
  the whole tree becomes www-data's, so nothing a scheduled command rewrites
  (today `database/data/digibee_connector_cards.json`) needs a `chown` of its
  own. No other `chown`, never `chmod -R`.
- A task that runs as root (`supervisor`) reads nothing from the folder: it
  installs from `$checkout`, a fresh clone in a root-only temp dir.
- Supervisor programs run as `user=www-data` and log to `/var/log`, never to
  `storage/` (supervisord opens the file as root and follows links).
- `artisan` refuses root, before the autoloader, when the folder or
  `bootstrap/cache` (whose PHP files it executes) belongs to another user, and
  prints the `sudo -u <owner> php artisan …` to type instead
  (`bootstrap/refuse-root.php`, plain PHP so `tests/Unit/RefuseRootTest.php`
  can call it). It catches a mistake, not an intruder; keep it the first thing
  `artisan` does.

## The server's crontab (state on 2026-12-09)

Root has NO crontab. On 2026-12-09 it was removed: it had been running this
app's and akop.com.br's `schedule:run` as root, plus a broken
`@daily chown root:www-data -R /var/www$`. www-data's crontab holds the three
`schedule:run` lines (akop.pro, isol, akop.com.br), with no `sudo`. Backups:
`/root/crontab-root.bak`, `/root/crontab-www-data.bak`.

If a scheduled task seems not to run, look in www-data's crontab; never add it
back to root's. The same day both apps' `.env` became `root:www-data` 0640:
www-data reads, only root writes, and `$handOver` leaves it alone. Still open:
akop.com.br's own deploy runs git as root.
