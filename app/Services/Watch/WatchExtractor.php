<?php

namespace App\Services\Watch;

use App\Exceptions\WatchExtractionFailed;
use App\Models\DocumentationPage;
use App\Models\WatchRule;
use App\Support\Documentation\DocumentationAgent;
use App\Support\Documentation\ModelJson;
use App\Support\Watch\WatchSection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Responses\AgentResponse;
use Throwable;

/** Asks the model what a page's candidate sections state. Returns its items unchecked. */
class WatchExtractor
{
    /**
     * Seconds to wait before asking a busy provider again. The first real run lost 9
     * of 25 pages to "overloaded" answers, the page with the only deadline among
     * them (2026-12-07), and nobody is waiting on this command.
     */
    private const WAITS = [5, 15, 45, 90];

    public function __construct(private readonly WatchPromptBuilder $prompts) {}

    /**
     * @param  list<WatchSection>  $sections
     * @param  ?Collection<int, WatchRule>  $rules
     * @return array<mixed>
     */
    public function extract(DocumentationPage $page, array $sections, bool $fresh = false, ?Collection $rules = null): array
    {
        $prompt = $this->prompts->userPrompt($page, $sections, $rules);

        // Keyed by everything the answer depends on. What is cached is the
        // reply to a text that was already redacted.
        $key = 'watch:reply:' . hash('sha256', implode("\0", [
            config('services.documentation_ai.provider'),
            config('services.documentation_ai.model'),
            config('services.documentation_ai.thinking'),
            $this->prompts->systemPrompt(),
            $prompt,
        ]));

        if (! $fresh && is_array($cached = Cache::get($key))) {
            return $cached;
        }

        // Twice: an unreadable answer is usually a one-off.
        $items = $this->items($this->ask($prompt)) ?? $this->items($this->ask($prompt));

        if ($items === null) {
            throw WatchExtractionFailed::unreadable();
        }

        Cache::put($key, $items, now()->addDays((int) config('watch.reply_cache_days')));

        return $items;
    }

    private function ask(string $prompt): string
    {
        return retry(
            array_map(fn (int $seconds): int => $seconds * 1000, self::WAITS),
            fn (): string => $this->prompt($prompt)->text,
            when: fn (Throwable $e): bool => $e instanceof ProviderOverloadedException || $e instanceof RateLimitedException,
        );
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
        return DocumentationAgent::ask(
            $this->prompts->systemPrompt(),
            $prompt,
            (int) config('services.documentation_ai.timeout'),
        );
    }
}
