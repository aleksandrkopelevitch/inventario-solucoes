<?php

use App\Actions\Digibee\IndexPipelineVocabulary;
use App\Support\Digibee\ParamRedactor;
use App\Support\Digibee\TenantVocabulary;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| What survives redaction
|--------------------------------------------------------------------------
*/

it('keeps names and expressions, and replaces anything that addresses a machine', function () {
    $redacted = (new ParamRedactor)->value([
        'url'               => 'https://interno.leomadeiras.com/api/v1/pedidos',
        'host'              => '10.158.1.37',
        'operation'         => 'POST',
        'stopOnClientError' => false,
        'connectTimeout'    => 30000,
        'body'              => '{{ message.$ }}',
        // A global's NAME is vocabulary — that is the whole point of the
        // artifact, and an invented one validates clean and dies at runtime.
        'headers'         => '{"x-api-key":"{{ global.promob-x-api-key }}"}',
        'objectStoreName' => 'token-cache',
        'documentation'   => 'Um parágrafo inteiro de explicação que não ensina forma nenhuma e só ocupa espaço.',
    ]);

    expect($redacted['url'])->toBe('<endpoint>')
        ->and($redacted['host'])->toBe('<endpoint>')
        ->and($redacted['operation'])->toBe('POST')
        ->and($redacted['stopOnClientError'])->toBeFalse()
        ->and($redacted['connectTimeout'])->toBe(30000)
        ->and($redacted['body'])->toBe('{{ message.$ }}')
        ->and($redacted['headers'])->toContain('global.promob-x-api-key')
        ->and($redacted['objectStoreName'])->toBe('token-cache')
        ->and($redacted['documentation'])->toBe('<string>');
});

it('does not let a Double Braces expression launder a literal address beside it', function () {
    // Found on the first real pull: this exact shape survived whole, because
    // "contains {{" was checked first and answered for the whole string.
    $redacted = (new ParamRedactor)->value([
        'url'      => 'https://leomadeiras.freshservice.com/api/v2/attachments/{{ message.id }}',
        'composed' => '{{ global.url-base-promob }}/Promob.Integration/api/Webhooks/Order',
    ]);

    expect($redacted['url'])->toBe('<endpoint>/api/v2/attachments/{{ message.id }}')
        // A URL composed from a GLOBAL keeps its name and its path: the host is
        // already abstracted, and the composition is the lesson.
        ->and($redacted['composed'])->toBe('{{ global.url-base-promob }}/Promob.Integration/api/Webhooks/Order');
});

/*
|--------------------------------------------------------------------------
| The index
|--------------------------------------------------------------------------
*/

function writePipeline(string $name, array $document): void
{
    Storage::disk('local')->put(
        config('services.digibee.pipelines_dir') . "/{$name}.json",
        (string) json_encode($document),
    );
}

function restStep(array $params, array $extra = []): array
{
    return [
        'meta'     => [],
        'flowSpec' => [
            'disconnected-root:0e1a' => [
                ['id' => 'a', 'type' => 'connector', 'name' => 'rest-connector-v2', 'params' => $params] + $extra,
            ],
        ],
    ];
}

beforeEach(function () {
    config()->set('services.digibee.vocabulary_path', sys_get_temp_dir() . '/digibee_vocabulary_test.json');
    TenantVocabulary::flush();
});

afterEach(fn () => @unlink(sys_get_temp_dir() . '/digibee_vocabulary_test.json'));

it('learns the real param keys, globals and accounts from the export', function () {
    Storage::fake('local');
    writePipeline('pedido', restStep(
        ['url'          => '{{ global.url-base-svl }}/pedidos', 'operation' => 'POST', 'stopOnClientError' => true],
        ['accountLabel' => 'svl-prod'],
    ));

    $report = app(IndexPipelineVocabulary::class)->handle();
    TenantVocabulary::flush();
    $vocabulary = new TenantVocabulary;

    expect($report['pipelines'])->toBe(1)
        ->and($vocabulary->globals())->toBe(['url-base-svl'])
        ->and($vocabulary->accounts())->toBe(['svl-prod'])
        ->and($vocabulary->forConnector('rest-connector-v2')['params'])
        // The documented parameter is called "Verb"; the JSON key is
        // `operation`, and no published page prints it.
        ->toHaveKeys(['url', 'operation', 'stopOnClientError']);
});

it('skips a pipeline that carries a literal credential instead of redacting around it', function () {
    Storage::fake('local');
    writePipeline('bom', restStep(['url' => '{{ global.a }}/x', 'operation' => 'GET']));
    writePipeline('vazado', restStep([
        'url'     => '{{ global.a }}/x',
        'headers' => '{"Authorization":"Bearer sk-live-AbCdEf0123456789AbCdEf0123456789"}',
    ]));

    $report = app(IndexPipelineVocabulary::class)->handle();

    expect($report['pipelines'])->toBe(1)
        ->and($report['skipped'])->toHaveCount(1)
        ->and($report['skipped'][0])->toContain('vazado');
});

it('says how our own pipelines spell a connector, and never invents one it has not seen', function () {
    Storage::fake('local');
    writePipeline('pedido', restStep(['url' => '{{ global.a }}/x', 'operation' => 'POST']));
    app(IndexPipelineVocabulary::class)->handle();
    TenantVocabulary::flush();

    $vocabulary = new TenantVocabulary;

    expect($vocabulary->toPrompt(['rest-connector-v2']))->toContain('`operation`')
        // A connector with no real usage has nothing to teach here, and
        // inventing a shape is exactly what this artifact exists to prevent.
        ->and($vocabulary->toPrompt(['sap-connector']))->toBe('')
        ->and($vocabulary->referenceSection())->toContain('global: `a`');
});
