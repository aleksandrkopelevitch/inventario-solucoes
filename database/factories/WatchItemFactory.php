<?php

namespace Database\Factories;

use App\Enums\WatchColumn;
use App\Enums\WatchKind;
use App\Enums\WatchOrigin;
use App\Enums\WatchStatement;
use App\Models\DocumentationPage;
use App\Models\WatchItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WatchItem> */
class WatchItemFactory extends Factory
{
    protected $model = WatchItem::class;

    public function definition(): array
    {
        $line = fake()->unique()->sentence(6);

        return [
            'kind'                  => WatchKind::Task,
            'statement'             => WatchStatement::Fact,
            'origin'                => WatchOrigin::Extracted,
            'board_column'          => WatchColumn::Triage,
            'title'                 => rtrim($line, '.'),
            'documentation_page_id' => DocumentationPage::factory(),
            'evidence'              => $line,
        ];
    }

    public function in(WatchColumn $column): static
    {
        return $this->state(['board_column' => $column, 'completed_at' => $column === WatchColumn::Done ? now() : null]);
    }

    public function question(): static
    {
        return $this->state(['statement' => WatchStatement::OpenQuestion]);
    }

    public function manual(): static
    {
        return $this->state(['origin' => WatchOrigin::Manual, 'documentation_page_id' => null, 'evidence' => null]);
    }
}
