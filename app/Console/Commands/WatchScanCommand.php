<?php

namespace App\Console\Commands;

use App\Actions\Watch\ReconcilePage;
use App\Actions\Watch\ScanPage;
use App\Actions\Watch\SyncOwnerlessCard;
use App\Models\DocumentationPage;
use App\Models\Solution;
use App\Models\WatchPageScan;
use App\Services\Watch\WatchBoard;
use App\Support\Watch\ScanReport;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/**
 * `watch:scan` reads the cadernos that changed since their last reading and
 * brings the board up to date: open tasks, missing owners, expirations
 * (docs-and-specs/proactive-watch.md §7.3). It runs daily, one page after the
 * other: nobody waits for it, and the provider is asked one thing at a time.
 *
 * `--dry-run` reads every page, stores nothing and writes a Markdown report on
 * the private disk: how a change of prompt is judged. Replies are cached by text
 * and prompt, so what one of the two asked, the other does not ask again.
 */
class WatchScanCommand extends Command
{
    /** A provider that is down should not be asked six hundred times. */
    private const MAX_FAILURES_IN_A_ROW = 5;

    protected $signature = 'watch:scan
        {--dry-run : Report what would be found, storing nothing}
        {--all : Read the pages that did not change too}
        {--notebook=* : Only these cadernos, by slug (also reads one that is switched off)}
        {--page= : Only this page, by slug}
        {--limit= : Stop after this many pages}
        {--no-model : Stop before the model: how many pages and characters would be sent}
        {--fresh : Ask the model again even where its reply is cached}';

    protected $description = 'Read the cadernos for open tasks, missing owners and expirations, and bring the board up to date';

    public function handle(ScanPage $scanPage, ReconcilePage $reconcile, SyncOwnerlessCard $catalog, WatchBoard $board): int
    {
        $store = ! $this->option('dry-run');
        $ask = ! $this->option('no-model');

        if ($store && ! $ask) {
            $this->components->error('--no-model only measures: use it with --dry-run.');

            return self::FAILURE;
        }

        $pages = $this->pages($store);
        $total = $this->option('limit') === null ? $pages->count() : min((int) $this->option('limit'), $pages->count());

        if ($total === 0) {
            $this->components->warn('No page matches.');

            return self::FAILURE;
        }

        $read = $store && ! $this->option('all') ? WatchPageScan::query()->pluck('content_hash', 'documentation_page_id') : collect();
        $scans = [];
        $created = $failures = 0;
        $bar = $this->output->createProgressBar($total);

        foreach ($pages->lazyById(50)->take($total) as $page) {
            $bar->advance();

            if ($read->get($page->getKey()) === WatchPageScan::hashOf($page)) {
                continue;
            }

            $scan = $scanPage->handle($page, $ask, (bool) $this->option('fresh'));

            if ($store) {
                $created += $reconcile->handle($scan);
                // Kept for the totals; the whole text of every page is not.
                $scan->lines = [];
            }

            $scans[] = $scan;

            // A page that asked nothing says nothing about the provider.
            if ($scan->calls > 0) {
                $failures = $scan->error === null ? 0 : $failures + 1;
            }

            if ($failures >= self::MAX_FAILURES_IN_A_ROW) {
                break;
            }
        }

        $bar->finish();
        $this->newLine(2);

        $report = new ScanReport($scans, Solution::query()->ownerless()->orderBy('name')->get(['id', 'name', 'slug']), $ask);

        foreach ($report->totals() as $label => $count) {
            $this->components->twoColumnDetail($label, number_format($count, 0, ',', '.'));
        }

        if ($store) {
            $catalog->handle();
            $this->components->twoColumnDetail('Itens novos no painel', (string) $created);
            $this->components->twoColumnDetail('Movidos para A fazer', (string) $board->startDue());
        } elseif (! $this->write($report)) {
            return self::FAILURE;
        }

        if ($failures >= self::MAX_FAILURES_IN_A_ROW) {
            $this->components->error(sprintf('Stopped after %d failures in a row: %s', $failures, end($scans)->error));
            $this->components->info('Run it again to continue: what was already answered is kept.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function write(ScanReport $report): bool
    {
        $path = 'watch/dry-run-' . now((string) config('app.display_timezone'))->format('Y-m-d-His') . '.md';
        $written = Storage::disk('local')->put($path, $report->markdown());

        $this->newLine();
        $written
            ? $this->components->info('Report: ' . Storage::disk('local')->path($path))
            : $this->components->error('The report could not be written to ' . Storage::disk('local')->path($path));

        return $written;
    }

    /** @return Builder<DocumentationPage> */
    private function pages(bool $store): Builder
    {
        $notebooks = (array) $this->option('notebook');

        return DocumentationPage::query()
            ->with(['notebook.solutions:id,name'])
            ->where(fn (Builder $query) => $query
                ->where('documentation', '<>', '')
                // A page that was emptied still has cards to answer for.
                ->when($store, fn (Builder $q) => $q->orWhereIn('id', WatchPageScan::query()->select('documentation_page_id'))))
            ->whereHas('notebook', fn (Builder $query) => $notebooks === []
                ? $query->where('watch_enabled', true)
                : $query->whereIn('slug', $notebooks))
            ->when($this->option('page'), fn (Builder $query, string $slug) => $query->where('slug', $slug));
    }
}
