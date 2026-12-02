<?php

use App\Actions\SplitFiscal\RefreshSplitFiscalBoard;
use App\Actions\SplitFiscal\SyncSplitFiscalExecutions;
use App\Enums\AccessLevel;
use App\Enums\AccessModule;
use App\Enums\SplitFiscalOutcome;
use App\Enums\UserRole;
use App\Models\DigibeeMonitorSession;
use App\Models\PublicLink;
use App\Models\SplitFiscalExecution;
use App\Models\SplitFiscalSync;
use App\Models\User;
use App\Support\SplitFiscal\ExecutionOutcome;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    config(['services.digibee.monitor.endpoint' => 'https://core.example.test']);
    Http::preventStrayRequests();
    Mail::fake();
});

/** An execution record as the Executions route answers it. */
function splitFiscalRecord(string $key, string $pipeline, array $request, array $response, string $at = '2026-12-02T12:00:00Z'): array
{
    return ['timestamp' => $at, 'attributes' => [
        'pipeline.name'             => $pipeline,
        'pipeline.version'          => '1.2',
        'pipeline.key'              => $key,
        'execution.elapsed_time_ms' => 850,
        'payload.request'           => json_encode($request),
        'payload.response'          => json_encode($response),
    ]];
}

/** The platform answering each pipeline with what `$byPipeline` holds. */
function splitFiscalFakePlatform(array $byPipeline): void
{
    Http::fake(['core.example.test/monitor/api/v1/executions*' => function (Request $request) use ($byPipeline) {
        $pipeline = json_decode($request->body(), true)['filters']['pipelineName'] ?? null;

        return Http::response(['data' => $byPipeline[$pipeline] ?? [], 'pagination' => ['hasNext' => false], 'total' => count($byPipeline[$pipeline] ?? [])]);
    }]);
}

function splitFiscalMember(): User
{
    $user = User::factory()->create(['role' => UserRole::Member->value]);

    foreach (AccessModule::cases() as $module) {
        $user->setAccessLevel($module, AccessLevel::None);
    }
    $user->save();

    return $user;
}

// ── the sync ────────────────────────────────────────────────────────────

it('copies every pipeline\'s executions, redacted, with outcome and reference', function () {
    $this->travelTo('2026-12-02 12:30:00');
    DigibeeMonitorSession::factory()->create();
    splitFiscalFakePlatform([
        'promoberp-nota-entrada' => [
            splitFiscalRecord('k-ok', 'promoberp-nota-entrada', ['numeroNota' => '123456', 'cnpj' => '12.345.678/0001-90', 'Authorization' => 'Basic c2VjcmV0'], ['code' => 200, 'body' => '{"ok":true}']),
        ],
        'promoberp-baixa-titulo' => [
            splitFiscalRecord('k-bad', 'promoberp-baixa-titulo', ['titulo' => 'T-99', 'email' => 'fulano@leo.com.br'], ['code' => 500, 'body' => 'SAP fora']),
            splitFiscalRecord('k-nocode', 'promoberp-baixa-titulo', ['titulo' => 'T-100'], ['mensagem' => 'recebido']),
        ],
    ]);

    $sync = app(SyncSplitFiscalExecutions::class)->handle(SplitFiscalSync::TRIGGER_SCHEDULE);

    expect($sync->error)->toBeNull()->and($sync->fetched)->toBe(3);
    Http::assertSentCount(5); // one read per pipeline

    $ok = SplitFiscalExecution::where('execution_key', 'k-ok')->sole();
    expect($ok->outcome)->toBe(SplitFiscalOutcome::Success)
        ->and($ok->status_code)->toBe(200)
        ->and($ok->reference)->toBe('123456')
        ->and($ok->elapsed_ms)->toBe(850)
        ->and($ok->request)->not->toContain('12.345.678/0001-90')->not->toContain('c2VjcmV0');

    $bad = SplitFiscalExecution::where('execution_key', 'k-bad')->sole();
    expect($bad->outcome)->toBe(SplitFiscalOutcome::Error)
        ->and($bad->reference)->toBe('T-99')
        ->and($bad->request)->not->toContain('fulano@leo.com.br');

    expect(SplitFiscalExecution::where('execution_key', 'k-nocode')->sole()->outcome)->toBe(SplitFiscalOutcome::Unknown);
});

it('upserts on the execution key and starts the next window where the last one ended', function () {
    DigibeeMonitorSession::factory()->create();
    $record = splitFiscalRecord('k-1', 'promoberp-nota-entrada', ['numeroNota' => '1'], ['code' => 200]);
    splitFiscalFakePlatform(['promoberp-nota-entrada' => [$record]]);

    $first = app(SyncSplitFiscalExecutions::class)->handle(SplitFiscalSync::TRIGGER_SCHEDULE);
    $this->travel(5)->minutes();
    $second = app(SyncSplitFiscalExecutions::class)->handle(SplitFiscalSync::TRIGGER_SCHEDULE);

    expect(SplitFiscalExecution::count())->toBe(1)
        ->and($second->window_from->equalTo($first->window_to->copy()->subMinutes(10)))->toBeTrue()
        ->and($first->window_from->equalTo($first->window_to->copy()->subHours(72)))->toBeTrue();
});

it('records a failed read without a session, tells the admins, and keeps the window', function () {
    splitFiscalFakePlatform([]);

    $sync = app(SyncSplitFiscalExecutions::class)->handle(SplitFiscalSync::TRIGGER_SCHEDULE);

    expect($sync->error)->toContain('Sessão da Digibee expirada')
        ->and(SplitFiscalSync::lastSucceeded())->toBeNull();
    Http::assertNothingSent();
});

it('runs from the schedule command', function () {
    DigibeeMonitorSession::factory()->create();
    splitFiscalFakePlatform([]);

    $this->artisan('split-fiscal:sync')->assertSuccessful();

    expect(SplitFiscalSync::lastSucceeded())->not->toBeNull();
});

it('reads an outcome without a code from the answer itself', function () {
    expect(ExecutionOutcome::outcome(null, '{"success":false}'))->toBe(SplitFiscalOutcome::Error)
        ->and(ExecutionOutcome::outcome(null, '{"status":"OK"}'))->toBe(SplitFiscalOutcome::Success)
        ->and(ExecutionOutcome::outcome(null, '{"errors":["x"]}'))->toBe(SplitFiscalOutcome::Error)
        ->and(ExecutionOutcome::outcome(null, 'texto'))->toBe(SplitFiscalOutcome::Unknown)
        ->and(ExecutionOutcome::outcome(404, null))->toBe(SplitFiscalOutcome::Error)
        // A reference inside a body that is JSON in a string; a masked value is skipped.
        ->and(ExecutionOutcome::reference('{"body":"{\"nota\":{\"numeroNota\":\"777\"}}"}', null))->toBe('777')
        ->and(ExecutionOutcome::reference('{"numeroNota":"[redacted]","titulo":"T-1"}', null))->toBe('T-1');
});

// ── the refresh button ──────────────────────────────────────────────────

it('refreshes at most once in ten seconds, whoever pressed first', function () {
    $this->freezeTime();
    DigibeeMonitorSession::factory()->create();
    splitFiscalFakePlatform(['promoberp-nota-entrada' => [splitFiscalRecord('k-1', 'promoberp-nota-entrada', [], ['code' => 200])]]);
    $link = PublicLink::generate(PublicLink::SPLIT_FISCAL);

    $this->actingAs(splitFiscalMember())->postJson(route('split-fiscal.refresh'))
        ->assertOk()->assertJson(['type' => 'success'])
        ->assertJsonPath('updatableSlots.0.id', 'split-fiscal-board')
        ->assertJsonPath('updatableSlots.1.id', 'split-fiscal-feed');

    // Someone else, on the magic link, two seconds later: refused, no read.
    auth()->logout();
    $this->travel(2)->seconds();
    $this->postJson(route('public.split-fiscal.refresh', $link->token))
        ->assertOk()->assertJson(['type' => 'warning'])
        ->assertJsonPath('message', fn (string $m) => str_contains($m, 'Aguarde'));

    expect(SplitFiscalSync::count())->toBe(1)
        ->and(RefreshSplitFiscalBoard::cooldownUntil())->not->toBeNull();

    $this->travel(9)->seconds();
    $this->postJson(route('public.split-fiscal.refresh', $link->token))->assertOk()->assertJson(['type' => 'success']);
    expect(SplitFiscalSync::count())->toBe(2);
});

it('does not start a second read while one holds the lock', function () {
    DigibeeMonitorSession::factory()->create();
    $lock = Cache::lock('split-fiscal:sync', 60);
    $lock->get();

    $this->actingAs(splitFiscalMember())->postJson(route('split-fiscal.refresh'))
        ->assertOk()->assertJson(['type' => 'info']);

    expect(SplitFiscalSync::count())->toBe(0);
    $lock->release();
});

// ── the screen ──────────────────────────────────────────────────────────

it('shows the board to any account, with the systems, the processes and the feed', function () {
    SplitFiscalSync::create(['trigger' => 'schedule', 'window_from' => now()->subHour(), 'window_to' => now(), 'started_at' => now(), 'finished_at' => now()]);
    $execution = SplitFiscalExecution::create([
        'execution_key' => 'k-1', 'pipeline' => 'promoberp-nota-entrada-retorno', 'executed_at' => now()->subMinutes(3),
        'status_code'   => 500, 'outcome' => 'error', 'elapsed_ms' => 1200, 'reference' => 'NF-4242',
        'request'       => '{"numeroNota":"NF-4242"}', 'response' => '{"code":500}',
    ]);

    $this->actingAs(splitFiscalMember())->get(route('split-fiscal.index'))->assertOk()
        ->assertSee('Split Fiscal')
        ->assertSee('Nota fiscal de entrada')
        ->assertSee('Status da nota de serviço')
        ->assertSee('Baixa de título')
        ->assertSee('promoberp-nota-servico-status-retorno')
        ->assertSee('NF-4242')
        ->assertSee('Ver envio e resposta')
        ->assertSee('Atualizar agora')
        ->assertSee(route('split-fiscal.executions.show', $execution), false)
        ->assertDontSee('Compartilhar painel');

    $this->actingAs(User::factory()->admin()->create())->get(route('split-fiscal.index'))->assertSee('Compartilhar painel');
});

it('filters the feed by status and reference', function () {
    foreach ([['k-1', 'error', 'NF-1'], ['k-2', 'success', 'NF-2']] as [$key, $outcome, $reference]) {
        SplitFiscalExecution::create(['execution_key' => $key, 'pipeline' => 'promoberp-nota-entrada', 'executed_at' => now()->subMinute(), 'outcome' => $outcome, 'reference' => $reference]);
    }

    $this->actingAs(splitFiscalMember())->get(route('split-fiscal.index', ['status' => 'error']))
        ->assertSee('NF-1')->assertDontSee('NF-2');
    $this->actingAs(splitFiscalMember())->get(route('split-fiscal.index', ['reference' => 'nf-2']))
        ->assertSee('NF-2')->assertDontSee('NF-1');
});

it('opens the stored payloads without calling Digibee', function () {
    $execution = SplitFiscalExecution::create([
        'execution_key' => 'k-1', 'pipeline' => 'promoberp-baixa-titulo', 'executed_at' => now(), 'outcome' => 'success',
        'request'       => '{"titulo":"T-7","body":"{\"valor\":10}"}', 'response' => '{"code":200}',
    ]);

    $html = $this->actingAs(splitFiscalMember())->getJson(route('split-fiscal.executions.show', $execution))->assertOk()->json('content');

    expect($html)->toContain('Envio')->toContain('Resposta')->toContain('T-7')
        // The body held as a JSON string is opened up for reading.
        ->toContain('&quot;valor&quot;: 10');
    Http::assertNothingSent();
});

it('answers the poll only once a newer read has finished', function () {
    $sync = SplitFiscalSync::create(['trigger' => 'schedule', 'window_from' => now()->subHour(), 'window_to' => now(), 'started_at' => now(), 'finished_at' => now()]);
    $user = splitFiscalMember();

    $this->actingAs($user)->getJson(route('split-fiscal.board', ['v' => $sync->id]))->assertOk()->assertExactJson([]);

    SplitFiscalSync::create(['trigger' => 'schedule', 'window_from' => now()->subHour(), 'window_to' => now(), 'started_at' => now(), 'finished_at' => now()]);

    $this->actingAs($user)->getJson(route('split-fiscal.board', ['v' => $sync->id]))->assertOk()
        ->assertJsonCount(2, 'updatableSlots');
});

it('warns when the last read failed', function () {
    SplitFiscalSync::create(['trigger' => 'schedule', 'window_from' => now()->subHour(), 'window_to' => now(), 'started_at' => now(), 'finished_at' => now(), 'error' => 'Sessão da Digibee expirada — renove.']);

    $this->actingAs(splitFiscalMember())->get(route('split-fiscal.index'))->assertOk()
        ->assertSee('A última leitura não deu certo')->assertSee('Sessão da Digibee expirada');
});

// ── the magic link ──────────────────────────────────────────────────────

it('serves the board, the poll and the payloads on the magic link, and stops on revoke', function () {
    $execution = SplitFiscalExecution::create(['execution_key' => 'k-1', 'pipeline' => 'promoberp-nota-entrada', 'executed_at' => now(), 'outcome' => 'success', 'reference' => 'NF-9']);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->postJson(route('split-fiscal.share'))->assertOk();
    $token = PublicLink::for(PublicLink::SPLIT_FISCAL)->token;
    auth()->logout();

    $this->get(route('public.split-fiscal', $token))->assertOk()
        ->assertSee('NF-9')
        ->assertSee(route('public.split-fiscal.executions.show', ['token' => $token, 'execution' => $execution]), false)
        ->assertSee(route('public.split-fiscal.refresh', $token), false)
        ->assertDontSee('Compartilhar painel');
    $this->getJson(route('public.split-fiscal.executions.show', ['token' => $token, 'execution' => $execution]))->assertOk();
    $this->getJson(route('public.split-fiscal.board', ['token' => $token, 'v' => 0]))->assertOk();
    $this->get(route('public.split-fiscal', 'wrong-token'))->assertNotFound();

    $this->actingAs($admin)->deleteJson(route('split-fiscal.unshare'))->assertOk();
    auth()->logout();
    $this->get(route('public.split-fiscal', $token))->assertNotFound();
});

it('lets only an admin share the dashboard', function () {
    $this->actingAs(splitFiscalMember())->postJson(route('split-fiscal.share'))->assertForbidden();
    $this->actingAs(splitFiscalMember())->deleteJson(route('split-fiscal.unshare'))->assertForbidden();

    expect(PublicLink::for(PublicLink::SPLIT_FISCAL))->toBeNull();
});

it('prunes what Digibee no longer keeps', function () {
    SplitFiscalExecution::create(['execution_key' => 'old', 'pipeline' => 'promoberp-nota-entrada', 'executed_at' => now()->subDays(11), 'outcome' => 'success']);
    SplitFiscalExecution::create(['execution_key' => 'new', 'pipeline' => 'promoberp-nota-entrada', 'executed_at' => now()->subDays(2), 'outcome' => 'success']);

    $this->artisan('model:prune', ['--model' => [SplitFiscalExecution::class]])->assertSuccessful();

    expect(SplitFiscalExecution::pluck('execution_key')->all())->toBe(['new']);
});
