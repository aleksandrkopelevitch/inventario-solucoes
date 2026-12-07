<?php

namespace App\Actions\Watch;

use App\Models\DocumentationPage;
use App\Models\WatchRule;
use App\Services\Watch\WatchExtractor;
use App\Services\Watch\WatchItemValidator;
use App\Support\Watch\CandidateFilter;
use App\Support\Watch\DateLiteral;
use App\Support\Watch\PageReader;
use App\Support\Watch\PageScan;
use App\Support\Watch\WatchSection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * Reads one page and says what it asks of somebody. Writes nothing.
 *
 * Page text → numbered, redacted lines (PageReader) → the sections worth a
 * model (CandidateFilter) → the model's items (WatchExtractor) → what the page
 * really backs (WatchItemValidator).
 */
class ScanPage
{
    public function __construct(
        private readonly PageReader $reader,
        private readonly CandidateFilter $filter,
        private readonly WatchExtractor $extractor,
        private readonly WatchItemValidator $validator,
    ) {}

    /** @param bool $ask false stops before the model: what WOULD be sent, and nothing spent */
    public function handle(DocumentationPage $page, bool $ask = true, bool $fresh = false): PageScan
    {
        $page->loadMissing(['notebook.solutions:id,name']);

        $scan = new PageScan($page);
        $sections = $this->reader->read((string) $page->title, (string) $page->documentation);
        $candidates = $this->filter->candidates($sections);

        $scan->lines = array_merge(...array_column($sections, 'lines'), ...[[]]);
        $scan->sections = count($sections);
        $scan->candidates = count($candidates);
        $scan->chars = array_sum(array_map(fn (WatchSection $section): int => $section->chars(), $candidates));

        $scan->newestDate = DateLiteral::newest($page->title . "\n" . implode("\n", array_map(
            fn (WatchSection $section): string => $section->heading . "\n" . implode("\n", array_column($section->lines, 'text')),
            $sections,
        )));
        $scan->exposed = array_values(array_filter($sections, fn (WatchSection $section): bool => $section->exposed !== []));

        $rules = $candidates === [] ? new Collection : WatchRule::reaching($page);

        foreach ($this->batches($candidates) as $batch) {
            $scan->calls++;

            if (! $ask) {
                continue;
            }

            // A model that fails costs the page its items, not what was already
            // read here without one: the exposed credentials above all.
            try {
                $this->validator->collect($this->extractor->extract($page, $batch, $fresh, $rules), $batch, $scan, $rules);
            } catch (Throwable $e) {
                report($e);
                $scan->error = Str::limit(class_basename($e) . ': ' . $e->getMessage(), 200);

                break;
            }
        }

        return $scan;
    }

    /**
     * @param  list<WatchSection>  $sections
     * @return list<list<WatchSection>>
     */
    private function batches(array $sections): array
    {
        $limit = max(1000, (int) config('watch.max_chars_per_call'));
        $batches = [];
        $size = 0;

        foreach ($sections as $section) {
            foreach ($this->split($section, $limit) as $part) {
                if ($batches === [] || $size + $part->chars() > $limit) {
                    $batches[] = [];
                    $size = 0;
                }

                $batches[count($batches) - 1][] = $part;
                $size += $part->chars();
            }
        }

        return $batches;
    }

    /** @return list<WatchSection> the section itself, or pieces of one too long for a call */
    private function split(WatchSection $section, int $limit): array
    {
        if ($section->chars() <= $limit) {
            return [$section];
        }

        $parts = [];
        $size = 0;

        foreach ($section->lines as $line) {
            $length = mb_strlen($line->text);

            if ($parts === [] || $size + $length > $limit) {
                $parts[] = new WatchSection($section->anchor, $section->heading);
                $size = 0;
            }

            $parts[count($parts) - 1]->lines[] = $line;
            $size += $length;
        }

        return $parts;
    }
}
