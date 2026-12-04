<?php

use App\Actions\Digibee\MoveFlowspecContextToNotebook;
use App\Enums\AccessLevel;
use App\Enums\AccessModule;
use App\Mcp\Actor;
use App\Mcp\ToolRegistry;
use App\Models\McpToken;
use App\Models\Notebook;
use App\Models\User;
use App\Services\DocumentationPageService;
use App\Services\Flowspec\DigibeeFlowspecAdvisor;
use App\Support\Digibee\FlowspecContextNotebook;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(LazilyRefreshDatabase::class);

/**
 * The house context for writing a flowSpec, after the Especialista em
 * Integrações was removed: a caderno the move fills once, and four MCP tools
 * that serve it with the platform rules, the connector reference and the
 * validator.
 */
function digibeeContextMcp(string $tool, array $arguments = []): array
{
    $result = test()->postJson(route('mcp.handle'), [
        'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments],
    ], ['Authorization' => 'Bearer ' . McpToken::mint('agente')['plain']])->assertOk()->json('result');

    return ['isError' => $result['isError'], 'text' => collect($result['content'])->pluck('text')->implode("\n")];
}

/** The two tables the Especialista kept, as the move finds them in production. */
function legacyFlowspecTables(): void
{
    Schema::create('flowspec_guidelines', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->text('content');
        $table->boolean('is_active')->default(true);
    });
    Schema::create('flowspec_examples', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->text('description')->nullable();
        $table->json('tags')->nullable();
        $table->json('flow_spec');
        $table->json('connectors')->nullable();
        $table->boolean('is_active')->default(true);
    });
}

/** The production shape: the sections under the "flow-spec" page of the platform docs caderno. */
function contextNotebookWith(array $guidelines = [], array $examples = [], array $references = []): Notebook
{
    $notebook = Notebook::create(['name' => 'Digibee — Documentação da plataforma', 'slug' => config('services.digibee.flowspec_context.notebook')]);
    $pages = app(DocumentationPageService::class);
    $root = config('services.digibee.flowspec_context.page') === '' ? null : $pages->create($notebook, 'Flow Spec');

    foreach ([FlowspecContextNotebook::GUIDELINES => $guidelines, FlowspecContextNotebook::EXAMPLES => $examples, FlowspecContextNotebook::REFERENCES => $references] as $section => $children) {
        $parent = $pages->create($notebook, $section, $root);

        foreach ($children as $title => $text) {
            $page = $pages->create($notebook, $title, $parent);
            $page->update(['documentation' => $text]);
        }
    }

    return $notebook;
}

it('moves every guideline and example into the caderno, keeping the inactive ones apart', function () {
    legacyFlowspecTables();
    DB::table('flowspec_guidelines')->insert([
        ['title' => 'Nomeie pipelines em kebab-case', 'content' => 'Sempre `dominio-acao`.', 'is_active' => true],
        ['title' => 'Regra antiga', 'content' => 'Não vale mais.', 'is_active' => false],
    ]);
    DB::table('flowspec_examples')->insert([
        'name'        => 'SFTP download',
        'description' => 'Baixa um arquivo do SFTP.',
        'tags'        => json_encode(['sftp']),
        'flow_spec'   => json_encode(['meta' => [], 'flowSpec' => ['disconnected-root:1' => []]]),
        'connectors'  => json_encode(['sftp-connector']),
        'is_active'   => true,
    ]);

    $counts = app(MoveFlowspecContextToNotebook::class)->handle();
    $again = app(MoveFlowspecContextToNotebook::class)->handle();

    $context = app(FlowspecContextNotebook::class);
    $example = $context->examples()->sole();

    expect($counts)->toBe(['guidelines' => 1, 'examples' => 1, 'inactive' => 1])
        ->and($again)->toBe($counts)
        ->and($context->root()->slug)->toBe('flow-spec')
        ->and($context->notebook()->pages()->count())->toBe(7)
        ->and($context->guidelines()->pluck('title')->all())->toBe(['Nomeie pipelines em kebab-case'])
        ->and($example->documentation)->toContain('Baixa um arquivo do SFTP.', '`sftp-connector`', '"disconnected-root:1"', '```json');
});

it('makes no caderno when there was nothing to move', function () {
    expect(app(MoveFlowspecContextToNotebook::class)->handle())->toBe(['guidelines' => 0, 'examples' => 0, 'inactive' => 0])
        ->and(Notebook::query()->count())->toBe(0);
});

it('offers the context tools to every account that reads the documentation, without the log tools', function () {
    $names = fn (User $user) => array_map(fn ($tool) => $tool->name(), app(ToolRegistry::class)->all(Actor::fromUser($user)));
    $closed = User::factory()->create();
    $closed->setAccessLevel(AccessModule::Documentation, AccessLevel::None);
    $closed->save();

    // A brand-new account: Reader of the documentation, None in Integrations.
    expect($names(User::factory()->create()))
        ->toContain('get_digibee_flowspec_guide', 'get_digibee_flowspec_example', 'get_digibee_flowspec_reference', 'get_digibee_connector_reference', 'validate_digibee_flowspec')
        ->not->toContain('search_digibee_logs')
        ->and($names($closed))->not->toContain('get_digibee_flowspec_guide');
});

it('finds the caderno and its page by slug, so renaming them keeps the tools working', function () {
    $notebook = contextNotebookWith(['Nomeie pipelines em kebab-case' => 'Sempre `dominio-acao`.']);
    $notebook->update(['name' => 'Outro nome']);
    $notebook->pages()->where('slug', 'flow-spec')->sole()->update(['title' => 'flowSpec']);

    expect(digibeeContextMcp('get_digibee_flowspec_guide')['text'])->toContain('Sempre `dominio-acao`.');
});

it('ignores sections outside the configured page, and reads root sections when no page is configured', function () {
    $notebook = Notebook::create(['name' => 'Docs', 'slug' => config('services.digibee.flowspec_context.notebook')]);
    $pages = app(DocumentationPageService::class);
    $pages->create($notebook, 'Nomeie pipelines', $pages->create($notebook, FlowspecContextNotebook::GUIDELINES));
    $context = app(FlowspecContextNotebook::class);

    expect($context->guidelines())->toBeEmpty();

    config(['services.digibee.flowspec_context.page' => '']);

    expect($context->guidelines()->pluck('title')->all())->toBe(['Nomeie pipelines']);
});

it('hands over the rules, the house guidelines, the catalog and the example index', function () {
    contextNotebookWith(
        ['Nomeie pipelines em kebab-case' => 'Sempre `dominio-acao`.'],
        ['SFTP download' => "Baixa um arquivo do SFTP.\n\n```json\n{}\n```"],
    );

    $answer = digibeeContextMcp('get_digibee_flowspec_guide');

    expect($answer['isError'])->toBeFalse()
        ->and($answer['text'])->toContain(
            'disconnected-root:<uuid v4>',
            '### Nomeie pipelines em kebab-case',
            'Sempre `dominio-acao`.',
            '"connector_names"',
            'SFTP download: Baixa um arquivo do SFTP.',
        );
});

it('serves one example by slug or by title, and names the others when it misses', function () {
    contextNotebookWith([], ['SFTP download' => "Baixa um arquivo.\n\n```json\n{\"flowSpec\":{}}\n```"]);
    $slug = app(FlowspecContextNotebook::class)->examples()->sole()->slug;

    expect(digibeeContextMcp('get_digibee_flowspec_example', ['example' => 'sftp download'])['text'])->toContain('"flowSpec"')
        ->and(digibeeContextMcp('get_digibee_flowspec_example', ['example' => $slug])['isError'])->toBeFalse();

    $miss = digibeeContextMcp('get_digibee_flowspec_example', ['example' => 'kafka']);
    expect($miss['isError'])->toBeTrue()->and($miss['text'])->toContain($slug);
});

it('says plainly when a connector has no reference instead of inventing one', function () {
    $answer = digibeeContextMcp('get_digibee_connector_reference', ['connectors' => ['conector-que-nao-existe']]);

    expect($answer['isError'])->toBeFalse()
        ->and($answer['text'])->toContain('Sem referência', 'Não invente');
});

it('validates a flowSpec, fixing what is mechanical and reporting the rest', function () {
    $root = 'disconnected-root:' . fake()->uuid();
    $document = ['meta' => [], 'flowSpec' => [$root => [
        ['type' => 'connector', 'name' => 'log-connector', 'id' => 'nao-e-uuid', 'params' => ['message' => 'oi']],
        ['type' => 'choice', 'name' => 'choice', 'id' => fake()->uuid(), 'when' => [['target' => 'branch-que-nao-existe', 'jsonPath' => '$.a']], 'otherwise' => $root],
    ]]];

    $data = json_decode(digibeeContextMcp('validate_digibee_flowspec', ['document' => $document])['text'], true);

    expect($data['valid'])->toBeFalse()
        ->and(implode(' ', $data['errors']))->toContain('branch-que-nao-existe')
        ->and($data['fixes'])->not->toBeEmpty()
        ->and($data['document'])->not->toBeNull();

    $text = digibeeContextMcp('validate_digibee_flowspec', ['document' => '{isto não é json']);
    expect($text['isError'])->toBeTrue()->and($text['text'])->toContain('não é um JSON válido');
});

it('lists the references in the guide and serves one on demand', function () {
    contextNotebookWith([], [], ['Erros conhecidos' => "Mensagem → causa → correção.\n\n| a | b |"]);

    expect(digibeeContextMcp('get_digibee_flowspec_guide')['text'])->toContain('## 6. Referências', '`erros-conhecidos` — Erros conhecidos: Mensagem → causa → correção.')
        ->and(digibeeContextMcp('get_digibee_flowspec_reference', ['reference' => 'erros conhecidos'])['text'])->toContain('| a | b |');

    $miss = digibeeContextMcp('get_digibee_flowspec_reference', ['reference' => 'kafka']);
    expect($miss['isError'])->toBeTrue()->and($miss['text'])->toContain('erros-conhecidos');
});

it('warns about the defects the house already paid for, without failing validation', function () {
    $root = 'disconnected-root:' . fake()->uuid();
    $rest = fake()->uuid();
    $document = ['meta' => [], 'flowSpec' => [
        $root => [
            ['type' => 'connector', 'name' => 'log-connector', 'id' => fake()->uuid(), 'params' => ['message' => 'Entrada {{ message.$ }}', 'logLevel' => 'INFO']],
            ['type' => 'connector', 'name' => 'rest-connector-v2', 'id' => $rest, 'params' => ['url' => '{{ global.url-base-scl }}/x', 'operation' => 'POST', 'stopOnClientError' => true, 'stopOnServerError' => false]],
            ['type' => 'choice', 'name' => '', 'id' => fake()->uuid(), 'when' => [['target' => 'erro', 'jsonPath' => '$.[?(@.status == 404)]']], 'otherwise' => 'erro'],
        ],
        'erro' => [
            ['type' => 'connector', 'name' => 'throw-error-connector', 'id' => fake()->uuid(), 'params' => ['customErrorEnabled' => true, 'customError' => 'Deu erro']],
        ],
    ]];

    $data = json_decode(digibeeContextMcp('validate_digibee_flowspec', ['document' => $document])['text'], true);
    $warnings = implode("\n", $data['warnings']);

    expect($data['valid'])->toBeTrue()
        ->and($warnings)->toContain('stopOnClientError', 'traz `code`, não `status`', '`customError` não é JSON válido', 'log de `{{ message.$ }}` na entrada');
});

it('does not warn about a customError that is a whole Double Braces expression', function () {
    $root = 'disconnected-root:' . fake()->uuid();
    $document = ['meta' => [], 'flowSpec' => [$root => [
        ['type' => 'connector', 'name' => 'throw-error-connector', 'id' => fake()->uuid(), 'params' => ['customErrorEnabled' => true, 'customError' => '{"code": 502, "error": {{ message.body }}}']],
    ]]];

    expect(app(DigibeeFlowspecAdvisor::class)->warnings($document))->toBe([]);
});

it('reads a param written as an object instead of failing the whole validation', function () {
    $root = 'disconnected-root:' . fake()->uuid();
    $document = ['meta' => [], 'flowSpec' => [
        $root => [
            ['type' => 'connector', 'name' => 'rest-connector-v2', 'id' => fake()->uuid(), 'params' => ['url' => 'https://x', 'operation' => 'POST', 'headers' => ['Content-Type' => 'application/x-www-form-urlencoded'], 'stopOnClientError' => false, 'stopOnServerError' => false]],
            ['type' => 'connector', 'name' => 'throw-error-connector', 'id' => fake()->uuid(), 'params' => ['customErrorEnabled' => true, 'customError' => ['code' => 502, 'error' => '{{ message.body }}']]],
        ],
    ]];

    $answer = digibeeContextMcp('validate_digibee_flowspec', ['document' => $document]);
    $warnings = implode("\n", json_decode($answer['text'], true)['warnings']);

    // The object is still read: the form-urlencoded in it is seen, and the
    // customError parses and has its numeric code.
    expect($answer['isError'])->toBeFalse()
        ->and($warnings)->toContain('form-urlencoded sem `rawMode: true`')
        ->not->toContain('customError');
});

it('tells the JSLT functions that lie apart from the real ones sharing their name', function (string $call, bool $warned) {
    $root = 'disconnected-root:' . fake()->uuid();
    $document = ['meta' => [], 'flowSpec' => [$root => [
        ['type' => 'connector', 'name' => 'jslt-connector', 'id' => fake()->uuid(), 'params' => ['payload' => '{{ message.$ }}', 'jsltExpr' => "let req = if (is-object(.body)) .body else .\n{ \"x\": {$call} }"]],
    ]]];

    expect(app(DigibeeFlowspecAdvisor::class)->warnings($document))->toHaveCount($warned ? 1 : 0);
})->with([
    'boolean()'             => ['boolean($req.flag)', true],
    'is-boolean()'          => ['is-boolean($req.flag)', false],
    'pad-left()'            => ['pad-left($req.n, 5, "0")', true],
    'a function of its own' => ['my-pad-left($req.n)', false],
]);

it('accepts any 2xx test right after a REST, and only that', function (string $jsonPath, bool $warned) {
    $root = 'disconnected-root:' . fake()->uuid();
    $document = ['meta' => [], 'flowSpec' => [$root => [
        ['type' => 'connector', 'name' => 'rest-connector-v2', 'id' => fake()->uuid(), 'params' => ['url' => 'https://x', 'operation' => 'GET', 'stopOnClientError' => false, 'stopOnServerError' => false]],
        ['type' => 'choice', 'name' => '', 'id' => fake()->uuid(), 'when' => [['target' => 'ok', 'jsonPath' => $jsonPath]], 'otherwise' => 'ok'],
    ]]];

    $warnings = app(DigibeeFlowspecAdvisor::class)->warnings($document);

    expect($warnings)->toHaveCount($warned ? 1 : 0);

    if ($warned) {
        expect($warnings[0])->toContain('traz `code`, não `status`');
    }
})->with([
    'the house spelling'  => ['$.[?(@.status >= 200 && @.status <= 299)]', false],
    'an open upper bound' => ['$.[?(@.status>=200 && @.status<300)]', false],
    'one status'          => ['$.[?(@.status == 201)]', false],
    'either of two'       => ['$.[?(@.status == 200 || @.status == 204)]', false],
    'a non-status field'  => ['$.[?(@.statusCode == 404)]', false],
    'a 404'               => ['$.[?(@.status == 404)]', true],
    'everything from 400' => ['$.[?(@.status >= 400)]', true],
    'a 2xx or a 404'      => ['$.[?(@.status == 200 || @.status == 404)]', true],
    'a negation'          => ['$.[?(@.status != 200)]', true],
    'a regex'             => ['$.[?(@.status =~ /4.*/)]', true],
]);
