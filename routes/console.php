<?php

use App\Enums\DigibeeBoard;
use App\Models\DigibeeLogLookup;
use App\Models\DigibeeLogReport;
use App\Models\McpWrite;
use App\Models\SplitFiscalErrorRollup;
use App\Models\SplitFiscalExecution;
use App\Models\SplitFiscalRollup;
use App\Models\SplitFiscalSync;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Digibee documentation
|--------------------------------------------------------------------------
|
| Mirrors docs.digibee.com and republishes it as a caderno. Both steps are
| safe to run here because both are public HTTP plus local writes — there is
| no credential involved anywhere in this path.
|
| Its sibling, `digibee:pipelines:pull`, is deliberately ABSENT: `digibeectl`
| authenticates with a credential that can create and delete deployments in
| production, and Digibee publishes no read-only alternative (their API
| product is in beta and covers metrics only). That pull belongs on a
| workstation or ops box, which publishes the derived
| `database/data/digibee_tenant_vocabulary.json` — the artifact travels, the
| credential does not. See App\Support\Digibee\DigibeectlClient.
|
| The import runs half an hour after the sync rather than being chained to
| it: they fail for unrelated reasons (HTTP vs. hundreds of database writes),
| and an import over last week's corpus is still a correct import.
|
*/
Schedule::command('digibee:docs:sync')
    ->weeklyOn(0, '03:00')
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command('digibee:docs:import')
    ->weeklyOn(0, '03:30')
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

/*
|--------------------------------------------------------------------------
| Documentation search
|--------------------------------------------------------------------------
|
| An index expires seven days after it was written, however often it is read,
| and a cold one is built by whichever reader searches first. Daily keeps every
| index a reader can reach inside its TTL; a run with nothing to build only
| pushes expiries back. After the Sunday Digibee import, which can rewrite a
| caderno. The deploy runs it too (Envoy.blade.php).
|
*/
Schedule::command('documentation:search-warm')
    ->dailyAt('04:00')
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

/*
|--------------------------------------------------------------------------
| The proactive watch
|--------------------------------------------------------------------------
|
| Reads the pages that changed since yesterday and brings "Acompanhamento" up
| to date, dates included: an item whose time has come moves to "A fazer" here.
| A page that failed is read again on the next run.
|
*/
Schedule::command('watch:scan')
    ->dailyAt('05:15')
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

// 08:00 in São Paulo. The command decides: the week's first mail is the summary and
// always goes out, so a Monday without one means the watch is not running.
Schedule::command('watch:notify')
    ->dailyAt('11:00')
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

/*
|--------------------------------------------------------------------------
| Digibee logs read through iSol
|--------------------------------------------------------------------------
|
| Collected reports (and their redacted files) and the who-asked-what record
| are kept as long as Digibee keeps production logs — ten days. A report that
| outlives its source is a copy nobody can check against it.
|
*/
Schedule::command('model:prune', ['--model' => [
    DigibeeLogReport::class,
    DigibeeLogLookup::class,
    // The MCP write log keeps its own retention (McpWrite::RETENTION_DAYS,
    // 180 days) — long enough to notice and revert a wrong edit.
    McpWrite::class,
    // The monitoring boards' read log, each board's kept for its own
    // `retention_days` (Digibee keeps ten). Their executions and counts are
    // pruned hourly, below.
    SplitFiscalSync::class,
]])
    ->dailyAt('04:30')
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

// The monitoring boards' executions, each pipeline's kept for its
// `detail_retention_hours` (VTEX's stock and price: 24 hours, ~3.9 million
// rows a day) or its board's `retention_days`, and their five-minute counts
// for `retention_days`. Hourly: once a day, "24 hours" would hold up to 48.
Schedule::command('model:prune', ['--model' => [
    SplitFiscalExecution::class,
    SplitFiscalRollup::class,
    SplitFiscalErrorRollup::class,
]])
    ->hourlyAt(17)
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

/*
|--------------------------------------------------------------------------
| "Monitoramento Digibee" dashboards
|--------------------------------------------------------------------------
|
| Copies each board's pipelines' executions from Digibee with the server's
| session (Split Fiscal, SVL ⇄ ERP, VTEX — App\Enums\DigibeeBoard), so the
| dashboards (`/split-fiscal` and its magic link, `/svl-erp`, `/vtex`) read a local
| table and never spend that session on a page view. A dashboard's "Atualizar
| agora" runs the same action, behind the same per-board lock. Without a
| session the run is recorded as failed and the admins are told
| (ServerSession), once per lapse.
|
*/
foreach (DigibeeBoard::cases() as $board) {
    Schedule::command('digibee-board:sync', [$board->value])
        ->everyFiveMinutes()
        ->onOneServer()
        ->withoutOverlapping()
        ->runInBackground();
}

/*
|--------------------------------------------------------------------------
| Housekeeping
|--------------------------------------------------------------------------
|
| Two things that only ever grew. Failed jobs are kept a month — long enough
| to read why something failed, not forever. Passport's revoked and expired
| tokens and authorization codes (every MCP connection mints them) are purged.
|
*/
Schedule::command('queue:prune-failed', ['--hours' => 720])
    ->weeklyOn(0, '05:00')
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command('passport:purge')
    ->weeklyOn(0, '05:10')
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();
