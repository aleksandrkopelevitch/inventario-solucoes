<?php

namespace App\Console\Commands;

use App\Actions\Watch\ScanPage;
use App\Enums\PersonSolutionRole;
use App\Models\DocumentationPage;
use App\Models\Solution;
use App\Support\Watch\ScanReport;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * `watch:scan --dry-run` — reads the cadernos and reports the open tasks,
 * missing owners and expirations it would put on the board.
 *
 * Only the dry run exists so far (docs-and-specs/proactive-watch.md §12, phase
 * 1a): it is how the prompt is judged against the real cadernos before anything
 * is stored or mailed. It writes one Markdown report on the private disk and
 * touches no table. Replies are cached by text and prompt, so a run that was
 * interrupted, or repeated after a fix in the validator, asks only for what it
 * has not been told.
 */
class WatchScanCommand extends Command
{
    /** A provider that is down should not be asked six hundred times. */
    private const MAX_FAILURES_IN_A_ROW = 5;

    protected $signature = 'watch:scan
        {--dry-run : Report what would be found, storing nothing (the only mode so far)}
        {--notebook=* : Only these cadernos, by slug (also reads one that is skipped by default)}
        {--page= : Only this page, by slug}
        {--limit= : Stop after this many pages}
        {--no-model : Stop before the model: how many pages and characters would be sent}
        {--fresh : Ask the model again even where its reply is cached}';

    protected $description = 'Read the cadernos for open tasks, missing owners and expirations, and report them without storing anything';

    public function handle(ScanPage $scanPage): int
    {
        if (! $this->option('dry-run')) {
            $this->components->error('Nothing is stored yet, so only --dry-run exists.');

            return self::FAILURE;
        }

        $ask = ! $this->option('no-model');
        $pages = $this->pages();
        $total = $this->option('limit') === null ? $pages->count() : min((int) $this->option('limit'), $pages->count());

        if ($total === 0) {
            $this->components->warn('No page matches.');

            return self::FAILURE;
        }

        $scans = [];
        $failures = 0;
        $bar = $this->output->createProgressBar($total);

        foreach ($pages->lazyById(50)->take($total) as $page) {
            $scans[] = $scan = $scanPage->handle($page, $ask, (bool) $this->option('fresh'));

            // A page that asked nothing says nothing about the provider.
            if ($scan->calls > 0) {
                $failures = $scan->error === null ? 0 : $failures + 1;
            }

            $bar->advance();

            if ($failures >= self::MAX_FAILURES_IN_A_ROW) {
                break;
            }
        }

        $bar->finish();
        $this->newLine(2);

        $report = new ScanReport($scans, $this->ownerlessSolutions(), $ask);

        foreach ($report->totals() as $label => $count) {
            $this->components->twoColumnDetail($label, number_format($count, 0, ',', '.'));
        }

        $path = 'watch/dry-run-' . now((string) config('app.display_timezone'))->format('Y-m-d-His') . '.md';

        if (! Storage::disk('local')->put($path, $report->markdown())) {
            $this->components->error('The report could not be written to ' . Storage::disk('local')->path($path));

            return self::FAILURE;
        }

        $this->newLine();
        $this->components->info('Report: ' . Storage::disk('local')->path($path));

        if ($failures >= self::MAX_FAILURES_IN_A_ROW) {
            $this->components->error(sprintf('Stopped after %d failures in a row: %s', $failures, end($scans)->error));
            $this->components->info('Run it again to continue: what was already answered is cached.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** @return Builder<DocumentationPage> */
    private function pages(): Builder
    {
        $notebooks = (array) $this->option('notebook');

        return DocumentationPage::query()
            ->with(['notebook.solutions:id,name'])
            ->whereNotNull('documentation')
            ->where('documentation', '<>', '')
            ->whereHas('notebook', fn (Builder $query) => $notebooks === []
                ? $query->whereNotIn('slug', (array) config('watch.skipped_notebooks'))
                : $query->whereIn('slug', $notebooks))
            ->when($this->option('page'), fn (Builder $query, string $slug) => $query->where('slug', $slug));
    }

    /**
     * Active solutions nobody answers for, whatever their criticality, which
     * most of them do not have.
     *
     * @return Collection<int, Solution>
     */
    private function ownerlessSolutions(): Collection
    {
        $roles = [PersonSolutionRole::Technical->value, PersonSolutionRole::Manager->value, PersonSolutionRole::Support->value];

        return Solution::query()
            ->where('status', 'active')
            ->whereDoesntHave('people', fn (Builder $query) => $query->whereIn('person_solution.role', $roles))
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);
    }
}
