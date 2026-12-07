<?php

namespace App\Services\Watch;

use App\Exceptions\WatchExtractionFailed;
use App\Models\DocumentationPage;
use App\Support\Documentation\ModelJson;
use App\Support\Watch\WatchSection;
use Illuminate\Support\Facades\Cache;
use Laravel\Ai\Responses\AgentResponse;

use function Laravel\Ai\agent;

/** Asks the model what a page's candidate sections state. Returns its items unchecked. */
class WatchExtractor
{
    public function __construct(private readonly WatchPromptBuilder $prompts) {}

    /**
     * @param  list<WatchSection>  $sections
     * @return array<mixed>
     */
    public function extract(DocumentationPage $page, array $sections, bool $fresh = false): array
    {
        $prompt = $this->prompts->userPrompt($page, $sections);

        // Keyed by everything the answer depends on. What is cached is the
        // reply to a text that was already redacted.
        $key = 'watch:reply:' . hash('sha256', implode("\0", [
            config('services.documentation_ai.provider'),
            config('services.documentation_ai.model'),
            $this->prompts->systemPrompt(),
            $prompt,
        ]));

        if (! $fresh && is_array($cached = Cache::get($key))) {
            return $cached;
        }

        // Twice: an unreadable answer is usually a one-off.
        $items = $this->items($this->prompt($prompt)->text) ?? $this->items($this->prompt($prompt)->text);

        if ($items === null) {
            throw WatchExtractionFailed::unreadable();
        }

        Cache::put($key, $items, now()->addDays((int) config('watch.reply_cache_days')));

        return $items;
    }

    /** @return array<mixed>|null null when the reply is not the object it was asked for */
    private function items(string $reply): ?array
    {
        $items = ModelJson::extract($reply)['items'] ?? null;

        return is_array($items) ? $items : null;
    }

    /** Protected so tests can substitute the real API call with a test double. */
    protected function prompt(string $prompt): AgentResponse
    {
        return agent(instructions: $this->prompts->systemPrompt())->prompt(
            $prompt,
            provider: config('services.documentation_ai.provider'),
            model: config('services.documentation_ai.model'),
            timeout: (int) config('services.documentation_ai.timeout'),
        );
    }
}
