<?php

namespace App\Console\Commands;

use App\Actions\Watch\EvaluatePage;
use App\Enums\WatchOrigin;
use App\Models\DocumentationPage;
use App\Models\WatchItem;
use App\Support\Watch\WatchFinding;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/**
 * `watch:evaluate` reads the pages behind the board again, with the model, prompt and
 * rules of now, and lists what changed. Nothing on the board changes.
 */
class WatchEvaluateCommand extends Command
{
    private const MAX_FAILURES_IN_A_ROW = 5;

    protected $signature = 'watch:evaluate
        {--notebook=* : Only these cadernos, by slug}
        {--limit= : Stop after this many pages}';

    protected $description = 'Read the pages behind the board again and compare, storing nothing';

    public function handle(EvaluatePage $evaluate): int
    {
        $pages = DocumentationPage::query()
            ->with('notebook.solutions:id,name')
            ->whereIn('id', WatchItem::query()->where('origin', WatchOrigin::Extracted)->select('documentation_page_id'))
            ->whereHas('notebook', fn (Builder $q) => $this->option('notebook') === []
                ? $q->where('watch_enabled', true)
                : $q->whereIn('slug', $this->option('notebook')));

        $total = min($pages->count(), (int) ($this->option('limit') ?? PHP_INT_MAX));

        if ($total === 0) {
            $this->components->warn('No page with items matches.');

            return self::FAILURE;
        }

        $sections = ['outside' => '', 'lost' => '', 'back' => '', 'extra' => '', 'failed' => ''];
        $counts = ['pages' => 0, 'expected' => 0, 'outside' => 0, 'lost' => 0, 'back' => 0, 'extra' => 0, 'failed' => 0];
        $failures = 0;
        $bar = $this->output->createProgressBar($total);

        foreach ($pages->lazyById(50)->take($total) as $page) {
            $result = $evaluate->handle($page);
            $name = "{$page->notebook->name} › {$page->title}";
            $bar->advance();
            $counts['pages']++;
            $counts['expected'] += $result['expected'];

            foreach (['outside', 'lost', 'back', 'extra'] as $key) {
                $counts[$key] += count($result[$key]);
                $sections[$key] .= implode('', array_map(
                    fn (WatchItem|WatchFinding $item): string => "- {$name}: **{$item->title}**" . ($item instanceof WatchItem && $item->confirmed_at !== null ? ' (confirmado)' : '') . ($item->risk === null ? '' : " · {$item->risk->label()}") . "\n  - " . str_replace("\n", ' … ', mb_strimwidth((string) $item->evidence, 0, 300, '…')) . "\n",
                    $result[$key],
                ));
            }

            $failures = $result['scan']->error === null ? 0 : $failures + 1;

            if ($failures > 0) {
                $counts['failed']++;
                $sections['failed'] .= "- {$name}: {$result['scan']->error}\n";
            }

            if ($failures >= self::MAX_FAILURES_IN_A_ROW) {
                break;
            }
        }

        $bar->finish();
        $this->newLine(2);

        return $this->report($counts, $sections, $failures >= self::MAX_FAILURES_IN_A_ROW);
    }

    /**
     * @param  array<string, int>  $counts
     * @param  array<string, string>  $sections
     */
    private function report(array $counts, array $sections, bool $stopped): int
    {
        $labels = [
            'pages'    => 'Páginas relidas',
            'expected' => 'Itens que deveriam ser encontrados',
            'outside'  => 'No painel, e fora do critério',
            'lost'     => 'Não encontrados desta vez',
            'back'     => 'Descartados como "Não é para o iSol acompanhar" que voltaram',
            'extra'    => 'Encontrados que o painel não tem',
            'failed'   => 'Páginas que falharam',
        ];

        $out = "# iSol proativo: comparação com o painel\n\nModelo: " . config('services.documentation_ai.model') . ', raciocínio ' . (config('services.documentation_ai.thinking') ?: 'padrão') . ". Nada foi gravado.\n\n| | |\n|---|---|\n";

        foreach ($labels as $key => $label) {
            $this->components->twoColumnDetail($label, (string) $counts[$key]);
            $out .= "| {$label} | {$counts[$key]} |\n";
        }

        foreach (array_filter($sections) as $key => $lines) {
            $out .= "\n## {$labels[$key]}\n\n{$lines}";
        }

        $path = 'watch/evaluate-' . now((string) config('app.display_timezone'))->format('Y-m-d-His') . '.md';
        $this->newLine();

        if (! Storage::disk('local')->put($path, $out)) {
            $this->components->error('The report could not be written to ' . Storage::disk('local')->path($path));

            return self::FAILURE;
        }

        $this->components->info('Report: ' . Storage::disk('local')->path($path));

        if ($stopped) {
            $this->components->error('Stopped after ' . self::MAX_FAILURES_IN_A_ROW . ' failures in a row.');
        }

        return $stopped ? self::FAILURE : self::SUCCESS;
    }
}
