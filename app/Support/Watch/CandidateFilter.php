<?php

namespace App\Support\Watch;

use App\Support\Fold;
use Carbon\CarbonImmutable;

/**
 * Decides, without a model, which sections are worth one. Words, recent dates
 * and the shape of a task table — see `config/watch.php` for the words.
 */
final class CandidateFilter
{
    /**
     * @param  list<WatchSection>  $sections
     * @return list<WatchSection>
     */
    public function candidates(array $sections): array
    {
        return array_values(array_filter($sections, $this->matches(...)));
    }

    public function matches(WatchSection $section): bool
    {
        if ($section->lines === []) {
            return false;
        }

        $stems = '/\b(?:' . implode('|', (array) config('watch.stems')) . ')/';
        $since = CarbonImmutable::now()->subDays((int) config('watch.recent_date_days'));

        if (preg_match($stems, Fold::text($section->heading)) === 1) {
            return true;
        }

        foreach ($section->lines as $line) {
            if (preg_match($stems, Fold::text($line->text)) === 1
                || $this->isTaskRow($line)
                || DateLiteral::anySince($line->text, $since)) {
                return true;
            }
        }

        return false;
    }

    private function isTaskRow(WatchLine $line): bool
    {
        $headers = Fold::text(implode(' ', array_keys($line->cells)));

        return preg_match('/\b(responsa|dono|owner)/', $headers) === 1
            && preg_match('/\b(status|situacao|andamento|prazo)/', $headers) === 1;
    }
}
