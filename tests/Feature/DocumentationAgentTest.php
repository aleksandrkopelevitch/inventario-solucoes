<?php

use App\Support\Documentation\DocumentationAgent;
use Illuminate\Support\Facades\Http;

/* What really goes over the wire to Gemini: the other tests replace the call itself. */

beforeEach(function () {
    config(['ai.providers.gemini.key' => 'fake', 'services.documentation_ai.provider' => 'gemini']);
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response([
        'candidates'    => [['content' => ['parts' => [['text' => 'ok']]], 'finishReason' => 'STOP']],
        'usageMetadata' => ['promptTokenCount' => 1, 'candidatesTokenCount' => 1],
    ])]);
});

it('asks the configured model, stating how much it thinks and no sampling', function () {
    config(['services.documentation_ai.model' => 'gemini-4-hydrogen', 'services.documentation_ai.thinking' => 'medium']);

    expect(DocumentationAgent::ask('Regras', 'Pergunta', 30)->text)->toBe('ok');

    Http::assertSent(fn ($request) => str_ends_with($request->url(), 'gemini-4-hydrogen:generateContent')
        && $request['generationConfig'] === ['thinkingConfig' => ['thinkingLevel' => 'medium']]);
});

it('leaves the model its own default when the level is empty', function () {
    config(['services.documentation_ai.thinking' => '']);

    DocumentationAgent::ask('Regras', 'Pergunta', 30);

    Http::assertSent(fn ($request) => ! isset($request['generationConfig']['thinkingConfig']));
});
