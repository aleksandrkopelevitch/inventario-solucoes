<?php

namespace App\Support\Documentation;

use Laravel\Ai\AnonymousAgent;
use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Responses\AgentResponse;

/**
 * The one way the app calls `services.documentation_ai`: the chat, the UML drafts
 * and the proactive watch.
 *
 * It states how much the model thinks. Each Gemini has its own default (3.8 Flash
 * "medium", 4 Hydrogen "high") and thinking is billed as output, so leaving it out
 * lets a model change also change the bill and the wait.
 */
class DocumentationAgent extends AnonymousAgent implements HasProviderOptions
{
    /** @param list<object> $attachments */
    public static function ask(string $instructions, string $prompt, int $timeout, array $attachments = []): AgentResponse
    {
        return (new self($instructions, [], []))->prompt(
            $prompt,
            attachments: $attachments,
            provider: config('services.documentation_ai.provider'),
            model: config('services.documentation_ai.model'),
            timeout: $timeout,
        );
    }

    /** @return array<string, mixed> */
    public function providerOptions(Lab|string $provider): array
    {
        $level = config('services.documentation_ai.thinking');

        return $provider === Lab::Gemini && filled($level) ? ['thinkingLevel' => $level] : [];
    }
}
