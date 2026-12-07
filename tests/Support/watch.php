<?php

use App\Actions\Watch\ReconcilePage;
use App\Actions\Watch\ScanPage;
use App\Models\DocumentationPage;
use App\Models\Notebook;
use App\Services\Watch\WatchExtractor;
use App\Services\Watch\WatchPromptBuilder;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\Usage;

/* The proactive watch's test doubles, shared by its test files. */

function fakeWatchModel(string|Throwable ...$replies): WatchExtractor
{
    $fake = new class($replies) extends WatchExtractor
    {
        /** @var list<string> */
        public array $prompts = [];

        /** @param list<string|Throwable> $replies */
        public function __construct(private array $replies)
        {
            parent::__construct(new WatchPromptBuilder);
        }

        protected function prompt(string $prompt): AgentResponse
        {
            $this->prompts[] = $prompt;
            $reply = count($this->replies) > 1 ? array_shift($this->replies) : ($this->replies[0] ?? '{"items": []}');

            if ($reply instanceof Throwable) {
                throw $reply;
            }

            return new AgentResponse('fake', $reply, new Usage(10, 20), new Meta('gemini', 'fake'));
        }
    };

    app()->instance(WatchExtractor::class, $fake);

    return $fake;
}

function watchReply(array ...$items): string
{
    return "```json\n" . json_encode(['items' => $items], JSON_UNESCAPED_UNICODE) . "\n```";
}

function watchItem(array $with = []): array
{
    return [...['kind' => 'task', 'statement' => 'fact', 'title' => 'Fazer algo', 'evidence' => [1], 'risk' => 'system'], ...$with];
}

function watchPage(string $markdown, array $notebook = []): DocumentationPage
{
    return DocumentationPage::factory()->for(Notebook::factory()->create($notebook))->create(['documentation' => $markdown]);
}

/** Reads `$page` with the model answering `$items`, and brings the board up to date. */
function watchRead(DocumentationPage $page, array ...$items): int
{
    fakeWatchModel(watchReply(...$items));

    return app(ReconcilePage::class)->handle(app(ScanPage::class)->handle($page->fresh(), fresh: true));
}

/** The shape found in clear text on a published page: base64 of a UUID. Generated, never a real one. */
function watchCredential(): string
{
    return base64_encode((string) Str::uuid());
}
