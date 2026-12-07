<?php

use App\Actions\Watch\ScanPage;
use App\Enums\PersonSolutionRole;
use App\Enums\WatchKind;
use App\Models\DocumentationPage;
use App\Models\Notebook;
use App\Models\Person;
use App\Models\Solution;
use App\Services\Watch\OwnerResolver;
use App\Services\Watch\WatchExtractor;
use App\Services\Watch\WatchPromptBuilder;
use App\Support\Watch\CandidateFilter;
use App\Support\Watch\ClearTextSecrets;
use App\Support\Watch\DateLiteral;
use App\Support\Watch\PageReader;
use App\Support\Watch\PeriodLiteral;
use App\Support\Watch\SourceStatus;
use App\Support\Watch\WatchSection;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\Usage;

uses(LazilyRefreshDatabase::class);

/*
 * Phase 1a of the proactive watch: `watch:scan --dry-run` reads the cadernos and
 * reports, storing nothing. Spec: docs-and-specs/proactive-watch.md.
 *
 * The model is a double here, so these tests say what happens to an answer,
 * never that the model gives the right one. That is what the dry run is for.
 */

beforeEach(fn () => $this->travelTo('2026-12-07 12:00:00'));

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
    return [...['kind' => 'task', 'statement' => 'fact', 'title' => 'Fazer algo', 'evidence' => [1]], ...$with];
}

function watchPage(string $markdown, array $notebook = []): DocumentationPage
{
    return DocumentationPage::factory()->for(Notebook::factory()->create($notebook))->create(['documentation' => $markdown]);
}

/** @return list<WatchSection> */
function watchSections(string $markdown): array
{
    return (new PageReader)->read('Página', $markdown);
}

function watchIsCandidate(string $markdown): bool
{
    return (new CandidateFilter)->candidates(watchSections($markdown)) !== [];
}

/** The shape found in clear text on a published page: base64 of a UUID. Generated, never a real one. */
function watchFakeKey(): string
{
    return base64_encode((string) Str::uuid());
}

const WATCH_TASKS = <<<'MD'
## Tarefas e pendências

| # | Tarefa | Responsável | Status | Observações |
|---|---|---|---|---|
| 1 | Atualizar a versão do SIAC em produção | Elaine Cristina e Juciane Silva | Em andamento | Prazo: 18/12/2026 |
| 2 | Plano de distribuição dos Smart POS | Elaine Cristina, com Amauri Costa | Aberto | Rollout a partir de 07/01/2027 |
| 3 | Definir política de rotação | TI Infraestrutura | 🔵 A iniciar | |
| 4 | Publicar o manual | Elaine Cristina | ✅ Resolvido | |
MD;

// --- Reading a page -------------------------------------------------------

it('reads a page as numbered lines, one per sentence and one per table row', function () {
    $sections = watchSections("Abertura da página.\n\n" . WATCH_TASKS . "\n\n### Notas\n\nPrimeira frase. Segunda frase.\n\n- item de lista");

    expect(array_map(fn ($s) => $s->heading, $sections))->toBe(['Página', 'Tarefas e pendências', 'Notas'])
        ->and($sections[0]->anchor)->toBeNull()
        ->and($sections[1]->anchor)->toBe('tarefas-e-pendências')
        ->and($sections[1]->lines)->toHaveCount(4)
        ->and($sections[1]->lines[0]->text)->toBe('#: 1 | Tarefa: Atualizar a versão do SIAC em produção | Responsável: Elaine Cristina e Juciane Silva | Status: Em andamento | Observações: Prazo: 18/12/2026')
        ->and(array_map(fn ($l) => $l->text, $sections[2]->lines))->toBe(['Primeira frase.', 'Segunda frase.', 'item de lista'])
        ->and(array_map(fn ($l) => $l->number, $sections[2]->lines))->toBe([6, 7, 8]);
});

it('leaves code and protected values out of the lines', function () {
    $sections = watchSections("O token é {% secret id=\"abc123\" %}valor-real-99{% endsecret %} e vence em 01/12/2027.\n\n```json\n{\"dataExpiracao\": \"2026-06-30\"}\n```");
    $text = json_encode($sections, JSON_UNESCAPED_UNICODE);

    expect($text)->not->toContain('valor-real-99')->not->toContain('dataExpiracao')
        ->and($sections[0]->lines[0]->text)->toContain(PageReader::PROTECTED);
});

// --- Credentials in clear text --------------------------------------------

it('removes and counts a key named by its column, its row or its line', function (Closure $markdown) {
    for ($i = 0; $i < 50; $i++) {
        $key = watchFakeKey();
        $sections = watchSections($markdown($key));
        $lines = json_encode(array_map(fn ($s) => [$s->heading, $s->lines], $sections), JSON_UNESCAPED_SLASHES);

        expect($lines)->not->toContain($key)
            ->and(array_merge(...array_map(fn ($s) => $s->exposed, $sections)))->toHaveCount(1)
            ->and(json_encode(array_map(fn ($s) => $s->exposed, $sections), JSON_UNESCAPED_SLASHES))->not->toContain($key)->toContain('48 caracteres');
    }
})->with([
    'column' => [fn (string $key) => "| Ambiente | API Key |\n|---|---|\n| PRD | `{$key}` |"],
    'row'    => [fn (string $key) => "| Item | Valor |\n|---|---|\n| Token PRD | {$key} |"],
    'first'  => [fn (string $key) => "| Senha | {$key} |\n|---|---|\n| Usuário | loja |"],
    'title'  => [fn (string $key) => "## Token {$key}\n\nTexto."],
    'line'   => [fn (string $key) => "A API Key de produção é {$key}."],
    'header' => [fn (string $key) => "Envie `x-api-key: {$key}` no cabeçalho."],
    'code'   => [fn (string $key) => "```bash\ncurl -H \"x-api-key: {$key}\" https://exemplo.com\n```"],
]);

it('removes a short password that follows its label', function () {
    [$text, $exposed] = ClearTextSecrets::redact('Usuário: loja01, senha: Leo@2026x');

    expect($text)->toBe('Usuário: loja01, senha: ' . ClearTextSecrets::PLACEHOLDER)->and($exposed)->toBe(['senha, 9 caracteres']);
});

it('does not report what only looks like a credential', function (string $text) {
    expect(ClearTextSecrets::redact($text)[1])->toBe([]);
})->with([
    'placeholder'   => 'Authorization: Bearer <token>',
    'masked'        => 'x-api-key: xxxxxxxxxxxx1234',
    'date'          => 'Token: 01/12/2027',
    'file'          => 'Secret endoflow-secrets: k8s/README.md:28-34',
    'pipeline name' => 'O token é usado pela pipeline zfl-cadastro-amigo-leo-v2',
    'prose'         => 'O token expira em 24/11/2027',
    'cut sample'    => '"access_token": "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9..."',
    'cut, far'      => 'O token devolvido tem a forma eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...',
    'rule as value' => '"password1": "obrigatorioParaCriacaoMin8caracteres"',
    'formula'       => 'Authorization: Basic base64(email:senha)',
    'made up'       => '"TOKEN": "TOKEN123456789"',
    'payment code'  => '"AuthorizationCode": "CHAR_11111111-2222-3333-4444-555555555555"',
    'url path'      => 'URL: https://api.exemplo.com.br/v1/AmigoLeo/Enviar-NF Header: Authorization: Bearer xxx',
    'payload id'    => "--header 'Authorization:' --data '<VERSAO>4</VERSAO><LOJA>1063</LOJA><ID_UNICO>11111111-2222-3333-4444-555555555555</ID_UNICO>'",
]);

it('does not take the neighbours of a label for its value', function (string $markdown) {
    expect(array_merge(...array_map(fn ($s) => $s->exposed, watchSections($markdown))))->toBe([]);
})->with([
    'execution id'  => "| Destino | Protocolo | Evidência |\n|---|---|---|\n| Viasoft | Authorization: Bearer | Execução `11111111-2222-3333-4444-555555555555` |",
    'endpoint name' => "| Pipeline | Uso | Endpoint |\n|---|---|---|\n| zfl-consulta-token | Consulta de token | zfl_consulta_token_v2 |",
]);

it('still reports a UUID that is the key', function (string $markdown) {
    expect(array_merge(...array_map(fn ($s) => $s->exposed, watchSections($markdown))))->toHaveCount(1);
})->with([
    'cell'  => "| Ambiente | API Key |\n|---|---|\n| PRD | 1a111111-2222-3333-4444-555555555555 |",
    'line'  => 'A API Key de produção é 1a111111-2222-3333-4444-555555555555.',
    'query' => 'Chame https://api.exemplo.com.br/v1/pedidos?api_key=1a111111-2222-3333-4444-555555555555',
]);

// --- Pre-filter -----------------------------------------------------------

it('sends every known positive to the model', function (string $markdown) {
    expect(watchIsCandidate($markdown))->toBeTrue();
})->with([
    'task table'        => WATCH_TASKS,
    'token with a date' => 'Token vigente: emitido em 01/12/2026, válido até 01/12/2027 14:09.',
    'client secret'     => 'O segredo do cliente do Entra ID expira em 24/11/2027.',
    'routine'           => 'A cada 6 meses, o Marketing passa um excel pro SAP.',
    'who renews'        => 'Onde ficam os certificados digitais e o CSC de cada UF; quem renova.',
    'recommendation'    => 'Recomenda-se a rotação trimestral das credenciais.',
    'wildcard'          => 'O HTTPS é terminado com o certificado coringa da Leo.',
    'bare date'         => 'SIAC atualizado em produção até 18/12/2026.',
    'plain table'       => "| Ação | Responsável | Situação |\n|---|---|---|\n| Falar com a loja | Elaine | Aberto |",
]);

it('keeps what has nothing to ask away from the model', function (string $markdown) {
    expect(watchIsCandidate($markdown))->toBeFalse();
})->with([
    'dependente' => 'O cadastro do dependente é independente do titular.',
    'manual'     => 'O envio é manual e usa o manual do fornecedor.',
    'payload'    => "```json\n{\"ExpirationDate\": \"06/2025\", \"status\": \"Pendente\"}\n```",
    'old date'   => 'O projeto começou em 10/02/2021.',
]);

// --- Literals -------------------------------------------------------------

it('parses a date as the page writes it', function (string $literal, ?string $label) {
    expect(DateLiteral::parse($literal)?->label())->toBe($label);
})->with([
    ['18/12/2026', '18/12/2026'],
    ['válido até 01/12/2027 14:09', '01/12/2027 14:09'],
    ['2027-11-24', '24/11/2027'],
    ['24 de novembro de 2027', '24/11/2027'],
    ['dezembro de 2027', '12/2027'],
    ['dez/2027', '12/2027'],
    ['06/2027', '06/2027'],
    ['31/02/2027', null],
    ['18/12', null],
    ['até o fim do ano', null],
    ['10.63.101.210', null],
]);

it('reads a time in Brazil and stores the moment in UTC', function () {
    expect(DateLiteral::parse('01/12/2027 14:09')->at->toIso8601String())->toBe('2027-12-01T17:09:00+00:00');
});

it('parses a period of days or longer, and nothing a machine would keep', function (string $literal, ?string $label) {
    expect(PeriodLiteral::parse($literal)?->label())->toBe($label);
})->with([
    ['A cada 6 meses', 'a cada 6 meses'],
    ['a cada seis meses', 'a cada 6 meses'],
    ['semanalmente', 'a cada semana'],
    ['rotação trimestral', 'a cada 3 meses'],
    ['todo mês', 'a cada mês'],
    ['toda segunda', 'a cada semana'],
    ['a cada 30 minutos', null],
    ['de 30 em 30 minutos', null],
    ['periodicamente', null],
    ['manual', null],
]);

it('knows a closed row from an open one', function (?string $status, bool $closed) {
    expect(SourceStatus::isClosed($status))->toBe($closed);
})->with([
    ['✅ Resolvido', true], ['Concluído', true], ['Feito', true], ['Cancelada', true],
    ['Em andamento', false], ['🔵 A iniciar', false], ['Não concluído', false],
    ['Parcialmente resolvido', false], ['Aberto', false], [null, false],
]);

// --- Owners ---------------------------------------------------------------

it('assigns people only when the cell is nothing but their names', function (string $literal, string $evidence, array $names, ?string $flag) {
    foreach (['Elaine Cristina', 'Juciane Silva', 'Amauri Costa', 'Damaris Silva'] as $name) {
        Person::factory()->create(['name' => $name]);
    }

    $owners = app(OwnerResolver::class)->resolve($literal, $evidence);

    expect(array_values($owners->people))->toBe($names)->and($owners->flag())->toBe($flag);
})->with([
    'one'           => ['Elaine Cristina', '', ['Elaine Cristina'], null],
    'pair'          => ['Elaine Cristina e Juciane Silva', '', ['Elaine Cristina', 'Juciane Silva'], null],
    'plus'          => ['Elaine Cristina + Juciane Silva', '', ['Elaine Cristina', 'Juciane Silva'], null],
    'folded'        => ['elaine  cristina', '', ['Elaine Cristina'], null],
    'helper'        => ['Elaine Cristina, com Amauri Costa', '', [], 'Responsável a confirmar'],
    'qualified'     => ['Damaris Silva (negócio)', '', [], 'Responsável a confirmar'],
    'to confirm'    => ['Damaris Silva', 'Responsável a confirmar', [], 'Responsável a confirmar'],
    'other confirm' => ['Damaris Silva', 'Quantidade a confirmar', ['Damaris Silva'], null],
    'team'          => ['TI Infraestrutura', '', [], 'Sem responsável'],
    'person + team' => ['Elaine Cristina e TI Sistemas', '', [], 'Responsável a confirmar'],
]);

it('does not choose between two people with one name', function () {
    Person::factory()->count(2)->create(['name' => 'Ana Souza']);

    expect(app(OwnerResolver::class)->resolve('Ana Souza', '')->flag())->toBe('Responsável a confirmar');
});

// --- From page to findings ------------------------------------------------

it('turns a task table into findings backed by its rows', function () {
    foreach (['Elaine Cristina', 'Juciane Silva', 'Amauri Costa'] as $name) {
        Person::factory()->create(['name' => $name]);
    }

    fakeWatchModel(watchReply(
        watchItem(['title' => 'Atualizar o SIAC em produção', 'evidence' => [1], 'due' => '18/12/2026', 'owner' => 'Elaine Cristina e Juciane Silva', 'status' => 'Em andamento']),
        watchItem(['title' => 'Distribuir os Smart POS', 'evidence' => [2], 'due' => '07/01/2027', 'owner' => 'Elaine Cristina, com Amauri Costa', 'status' => 'Aberto']),
        watchItem(['title' => 'Definir política de rotação', 'evidence' => [3], 'owner' => 'TI Infraestrutura', 'status' => '🔵 A iniciar']),
        watchItem(['title' => 'Publicar o manual', 'evidence' => [4], 'owner' => 'Elaine Cristina', 'status' => '✅ Resolvido']),
    ));

    $scan = app(ScanPage::class)->handle(watchPage(WATCH_TASKS));
    [$siac, $pos, $rotation] = $scan->findings;

    expect($scan->findings)->toHaveCount(3)
        ->and($scan->closed)->toBe(1)
        ->and($siac->due->label())->toBe('18/12/2026')
        ->and($siac->missing())->toBe([])
        ->and($siac->anchor)->toBe('tarefas-e-pendências')
        ->and($siac->evidence)->toContain('Atualizar a versão do SIAC em produção')
        // "A partir de" is a start: the task stays, the date does not.
        ->and($pos->due)->toBeNull()
        ->and($pos->missing())->toBe(['Responsável a confirmar', 'Sem data'])
        ->and($rotation->missing())->toBe(['Sem responsável', 'Sem data']);
});

it('drops a literal the page does not have, and keeps the item', function () {
    fakeWatchModel(watchReply(watchItem(['title' => 'Definir o prazo', 'due' => '31/12/2026', 'owner' => 'Fulano de Tal'])));

    [$finding] = app(ScanPage::class)->handle(watchPage('Falta definir o prazo da migração.'))->findings;

    expect($finding->due)->toBeNull()
        ->and($finding->owners->literal)->toBeNull()
        ->and($finding->notes)->toHaveCount(2);
});

it('replaces a title that carries a number the page does not', function () {
    fakeWatchModel(watchReply(watchItem(['title' => 'Migrar 40 lojas'])));

    [$finding] = app(ScanPage::class)->handle(watchPage('Falta definir a migração das lojas.'))->findings;

    expect($finding->title)->toBe('Falta definir a migração das lojas.');
});

it('rejects an item with nothing on the page behind it', function (array $item, string $reason) {
    fakeWatchModel(watchReply(watchItem($item)));

    $scan = app(ScanPage::class)->handle(watchPage('A carga roda diariamente, a cada 30 minutos.'));

    expect($scan->findings)->toBe([])->and($scan->rejections[0]['reason'])->toBe($reason);
})->with([
    'no evidence'   => [['evidence' => []], 'sem linha de evidência'],
    'unknown line'  => [['evidence' => [99]], 'cita uma linha que não existe'],
    'unknown kind'  => [['kind' => 'alert'], 'tipo desconhecido'],
    'machine clock' => [['kind' => 'recurring', 'period' => 'a cada 30 minutos'], 'rotina sem período de dias ou mais'],
]);

it('reads the limit out of a quote that also holds the issue date', function () {
    fakeWatchModel(watchReply(watchItem([
        'kind'         => 'expiration', 'title' => 'Renovar o token', 'due' => 'Emitido em 01/12/2026, válido até 01/12/2027 14:09',
        'instructions' => [2], 'contacts' => ['Devpartner', 'Inventado'],
    ])));

    [$finding] = app(ScanPage::class)->handle(watchPage("Emitido em 01/12/2026, válido até 01/12/2027 14:09\n\nAbrir a RD na Devpartner com antecedência."))->findings;

    expect($finding->kind)->toBe(WatchKind::Expiration)
        ->and($finding->due->label())->toBe('01/12/2027 14:09')
        ->and($finding->instructions)->toBe(['Abrir a RD na Devpartner com antecedência.'])
        ->and($finding->contacts)->toBe(['Devpartner']);
});

it('discards what already happened', function () {
    fakeWatchModel(watchReply(watchItem(['statement' => 'historical'])));

    $scan = app(ScanPage::class)->handle(watchPage('Os tokens anteriores venceram em 28/11/2026.'));

    expect($scan->findings)->toBe([])->and($scan->historical)->toBe(1);
});

it('shortens a long evidence around the item instead of losing it', function () {
    fakeWatchModel(watchReply(watchItem([
        'kind' => 'expiration', 'title' => 'Renovar o token', 'evidence' => range(1, 20),
        'due'  => '01/12/2027', 'owner' => 'Equipe distante',
    ])));

    $lines = array_map(fn (int $n): string => "Passo {$n} da renovação do token.", range(1, 20));
    $lines[0] = 'Equipe distante cuida de outro assunto.';
    $lines[17] = 'O token vence em 01/12/2027.';

    $scan = app(ScanPage::class)->handle(watchPage(implode("\n\n", $lines)));

    expect($scan->rejections)->toBe([])
        ->and($scan->findings)->toHaveCount(1)
        ->and($scan->findings[0]->due)->not->toBeNull()
        ->and($scan->findings[0]->evidence)->toStartWith('O token vence em 01/12/2027.')->not->toContain('Equipe distante')
        ->and(explode("\n", $scan->findings[0]->evidence))->toHaveCount(12)
        ->and($scan->findings[0]->owners->people ?? [])->toBeEmpty()
        ->and($scan->findings[0]->notes)->toContain('trecho longo demais, reduzido às linhas mais próximas');
});

it('knows a ticked list item is done, whatever the model says', function (string $gap) {
    $model = fakeWatchModel(watchReply(
        watchItem(['title' => 'Configurar a account', 'evidence' => [1, 2]]),
        watchItem(['title' => 'Entregar a API Key', 'evidence' => [1, 4]]),
        watchItem(['title' => 'Testar em PRD', 'evidence' => [2, 5]]),
    ));

    $scan = app(ScanPage::class)->handle(watchPage("Itens a concluir, pendentes:\n\n" . implode($gap, [
        '- [x] Account **nova** na Digibee. Com as duas credenciais.',
        '- [ ] API Key entregue ao time',
        '- [ ] Teste em PRD',
    ])));

    expect(array_column($scan->findings, 'title'))->toBe(['Entregar a API Key', 'Testar em PRD'])
        ->and($scan->closed)->toBe(1)
        ->and($model->prompts[0])->toContain('[2] ✅ Concluído: Account nova na Digibee.')->toContain('[4] API Key entregue ao time');
})->with(['tight list' => "\n", 'loose list' => "\n\n"]);

it('leaves the phases of a project out, and nothing that expires', function () {
    fakeWatchModel(watchReply(
        watchItem(['title' => 'Realizar testes integrados', 'evidence' => [1], 'project_phase' => true]),
        watchItem(['title' => 'Definir o contrato', 'evidence' => [2], 'project_phase' => false]),
        watchItem(['title' => 'Renovar o certificado', 'evidence' => [3], 'kind' => 'expiration', 'project_phase' => true]),
    ));

    $scan = app(ScanPage::class)->handle(watchPage("- F7 Testes integrados: pendente\n- Contrato: a definir\n- O certificado vence em 10/03/2027"));

    expect(array_column($scan->findings, 'title'))->toBe(['Definir o contrato', 'Renovar o certificado'])
        ->and($scan->phases)->toBe(['Realizar testes integrados']);
});

it('never puts a credential in the prompt', function () {
    $model = fakeWatchModel();
    $key = watchFakeKey();

    app(ScanPage::class)->handle(watchPage("## Chaves\n\nPendente: rotação da chave.\n\n| Ambiente | API Key |\n|---|---|\n| PRD | {$key} |\n| QA | {% secret id=\"abc123\" %}outro-valor-77{% endsecret %} |"));

    expect($model->prompts)->toHaveCount(1)
        ->and($model->prompts[0])->toContain('Pendente: rotação da chave.')
        ->not->toContain($key)->not->toContain('outro-valor-77');
});

it('asks nothing about a page with no candidate section', function () {
    $model = fakeWatchModel();

    expect(app(ScanPage::class)->handle(watchPage('Visão geral do sistema.'))->calls)->toBe(0)
        ->and($model->prompts)->toBe([]);
});

it('splits a long page into calls without losing a line', function () {
    config(['watch.max_chars_per_call' => 1000]);
    $model = fakeWatchModel();

    app(ScanPage::class)->handle(watchPage("## Pendências\n\n" . implode("\n", array_map(fn (int $i) => "- Tarefa pendente número {$i} com uma descrição de tamanho razoável", range(1, 60)))));

    $sent = implode("\n", $model->prompts);

    expect(count($model->prompts))->toBeGreaterThan(1);

    foreach (range(1, 60) as $i) {
        expect(substr_count($sent, "número {$i} com"))->toBe(1);
    }
});

it('reuses a reply for the same text, and asks again when told to', function () {
    $model = fakeWatchModel();
    $page = watchPage('Pendente: falar com a loja.');

    app(ScanPage::class)->handle($page);
    app(ScanPage::class)->handle($page);
    expect($model->prompts)->toHaveCount(1);

    app(ScanPage::class)->handle($page, fresh: true);
    expect($model->prompts)->toHaveCount(2);
});

it('waits for a busy provider instead of losing the page', function () {
    Sleep::fake();
    $model = fakeWatchModel(new ProviderOverloadedException('overloaded'), RateLimitedException::forProvider('gemini'), watchReply(watchItem()));

    $scan = app(ScanPage::class)->handle(watchPage('Pendente: falar com a loja.'));

    expect($scan->error)->toBeNull()->and($scan->findings)->toHaveCount(1)->and($model->prompts)->toHaveCount(3);
    Sleep::assertSleptTimes(2);
});

it('gives up on a provider that stays busy, and says so', function () {
    Sleep::fake();
    $model = fakeWatchModel(new ProviderOverloadedException('overloaded'));

    expect(app(ScanPage::class)->handle(watchPage('Pendente: falar com a loja.'))->error)->toContain('ProviderOverloadedException')
        ->and($model->prompts)->toHaveCount(5);
});

it('links and quotes the row of the task, not the context cited before it', function () {
    fakeWatchModel(watchReply(watchItem([
        'title'  => 'Definir política de rotação', 'evidence' => [1, 4], 'instructions' => [1, 4],
        'status' => '🔵 A iniciar', 'owner' => 'TI Infraestrutura',
    ])));

    [$finding] = app(ScanPage::class)->handle(watchPage("## Segurança\n\nDefinir rotação com o time Promob.\n\n" . WATCH_TASKS))->findings;

    expect($finding->anchor)->toBe('tarefas-e-pendências')
        ->and($finding->evidence)->toStartWith('#: 3 | Tarefa: Definir política de rotação')
        ->and($finding->instructions)->toBe(['Definir rotação com o time Promob.']);
});

it('asks twice for a readable answer', function () {
    $model = fakeWatchModel('não sei', watchReply(watchItem()));

    expect(app(ScanPage::class)->handle(watchPage('Pendente: falar com a loja.'))->findings)->toHaveCount(1)
        ->and($model->prompts)->toHaveCount(2);
});

// --- The command ----------------------------------------------------------

function watchReport(): string
{
    $files = Storage::disk('local')->files('watch');
    expect($files)->toHaveCount(1);

    return Storage::disk('local')->get($files[0]);
}

it('refuses to run without --dry-run', function () {
    $this->artisan('watch:scan')->assertFailed();
});

it('finds the latest date on a page', function (string $text, ?string $date) {
    expect(DateLiteral::newest($text)?->toDateString())->toBe($date);
})->with([
    ['Crise Amigo Leo - 03/2026', '2026-03-31'],
    ['Aberto em 10/02/2026, resolvido em 16/02/2026', '2026-02-16'],
    ['Iniciado em jan/2026 e revisto em 5 de março de 2026', '2026-03-05'],
    ['Válido até 31/12/9999, criado em 2026-01-30', '2026-01-30'],
    ['Prazo: 17/04 às 17:30h', null],
]);

it('lists apart what the dates say is old', function () {
    Storage::fake('local');
    watchPage("Reunião de 16/02/2026.\n\nPendente: plano antigo.");
    watchPage("Reunião de 18/11/2026.\n\nPendente: plano atual.");
    watchPage('Pendente: plano sem data.');
    watchPage("Revisto em 01/12/2026.\n\nPendente: entrega vencida, prazo 17/04/2026.");
    fakeWatchModel(
        watchReply(watchItem(['title' => 'Plano antigo', 'evidence' => [2]])),
        watchReply(watchItem(['title' => 'Plano atual', 'evidence' => [2]])),
        watchReply(watchItem(['title' => 'Plano sem data', 'evidence' => [1]])),
        watchReply(watchItem(['title' => 'Entrega vencida', 'evidence' => [2], 'due' => '17/04/2026'])),
    );

    $this->artisan('watch:scan', ['--dry-run' => true])->assertSuccessful();
    [$current, $old] = explode('## Possivelmente antigos', watchReport());

    expect($current)->toContain('Plano atual')->toContain('Plano sem data')->not->toContain('Plano antigo')->not->toContain('Entrega vencida')
        ->and($old)->toContain('- Plano antigo')->toContain('- Entrega vencida (prazo: 17/04/2026)');
});

it('takes a page retired by its own title as old, whatever its dates', function (string $title, bool $old) {
    $page = watchPage("Revisto em 01/12/2026.\n\nPendente: confirmar os paths.");
    $page->update(['title' => $title]);
    fakeWatchModel(watchReply(watchItem(['evidence' => [2]])));

    $scan = app(ScanPage::class)->handle($page);

    expect($scan->isStale($scan->findings[0]))->toBe($old);
})->with([
    ['Integração Access One - [deprecated]', true],
    ['Fluxo antigo (Obsoleto)', true],
    ['Integração Access One', false],
]);

it('names the phases it left out', function () {
    Storage::fake('local');
    watchPage('F7 Testes integrados: pendente.');
    fakeWatchModel(watchReply(watchItem(['title' => 'Realizar testes integrados', 'project_phase' => true])));

    $this->artisan('watch:scan', ['--dry-run' => true])->assertSuccessful();

    expect(watchReport())->toContain('| Fases de projeto (ignoradas) | 1 |')->toContain(': Realizar testes integrados')->not->toContain('## Tarefa em aberto');
});

it('reports what it found and writes to no table', function () {
    Storage::fake('local');
    Person::factory()->create(['name' => 'Elaine Cristina']);
    $owned = Solution::factory()->create(['name' => 'SIAC', 'status' => 'active']);
    $owned->people()->attach(Person::factory()->create(), ['role' => PersonSolutionRole::Technical->value]);
    $vendorOnly = Solution::factory()->create(['name' => 'Digibee', 'status' => 'active']);
    $vendorOnly->people()->attach(Person::factory()->create(), ['role' => PersonSolutionRole::VendorContact->value]);

    $key = watchFakeKey();
    watchPage("## Pontos em aberto\n\nElaine Cristina deve concluir a homologação até 18/12/2026.\n\nA API Key é {$key}.");
    fakeWatchModel(watchReply(watchItem(['title' => 'Concluir a homologação', 'due' => 'até 18/12/2026', 'owner' => 'Elaine Cristina'])));

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->artisan('watch:scan', ['--dry-run' => true])->assertSuccessful();
    $writes = array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $sql) => preg_match('/^\s*(insert|update|delete)/i', $sql) === 1);

    expect($writes)->toBe([])
        ->and(watchReport())
        ->toContain('**Concluir a homologação**')->toContain('**18/12/2026**')->toContain('Elaine Cristina')
        ->toContain('Possíveis credenciais em texto aberto')->not->toContain($key)
        ->toContain('Soluções ativas sem responsável (1)')->toContain('[Digibee]')->not->toContain('[SIAC]');
});

it('skips the configured cadernos unless one is named', function () {
    Storage::fake('local');
    $model = fakeWatchModel();
    watchPage('Pendente: no rascunho.', ['name' => 'Rascunho', 'slug' => 'rascunho']);
    watchPage('Pendente: no caderno comum.');

    $this->artisan('watch:scan', ['--dry-run' => true])->assertSuccessful();
    expect($model->prompts)->toHaveCount(1)->and($model->prompts[0])->toContain('no caderno comum');

    $this->artisan('watch:scan', ['--dry-run' => true, '--notebook' => ['rascunho']])->assertSuccessful();
    expect($model->prompts)->toHaveCount(2)->and($model->prompts[1])->toContain('no rascunho');
});

it('measures without asking the model', function () {
    Storage::fake('local');
    $model = fakeWatchModel();
    watchPage('Pendente: falar com a loja.');

    $this->artisan('watch:scan', ['--dry-run' => true, '--no-model' => true])->assertSuccessful();

    expect($model->prompts)->toBe([])->and(watchReport())->toContain('O modelo não foi consultado');
});

it('goes on after a page that fails, and stops when every page does', function () {
    Storage::fake('local');
    watchPage('Pendente: primeira.');
    watchPage('Pendente: segunda.');
    fakeWatchModel(new RuntimeException('fora do ar'), watchReply(watchItem()));

    $this->artisan('watch:scan', ['--dry-run' => true])->assertSuccessful();
    expect(watchReport())->toContain('RuntimeException: fora do ar')->toContain('**Fazer algo**');

    foreach (range(1, 8) as $i) {
        watchPage("Pendente: outra {$i}.");
        watchPage('Visão geral, sem nada a perguntar.');
    }

    $model = fakeWatchModel(new RuntimeException('fora do ar'));
    $this->artisan('watch:scan', ['--dry-run' => true, '--fresh' => true])->assertFailed();
    expect($model->prompts)->toHaveCount(5);
});
