<?php

use App\Actions\SplitFiscal\RederiveSplitFiscalExecutions;
use App\Actions\SplitFiscal\RefreshSplitFiscalBoard;
use App\Actions\SplitFiscal\RollUpSplitFiscalExecutions;
use App\Actions\SplitFiscal\SyncSplitFiscalExecutions;
use App\Enums\AccessLevel;
use App\Enums\AccessModule;
use App\Enums\DigibeeBoard;
use App\Enums\SplitFiscalOutcome;
use App\Enums\UserRole;
use App\Models\DigibeeMonitorSession;
use App\Models\PublicLink;
use App\Models\SplitFiscalExecution;
use App\Models\SplitFiscalSync;
use App\Models\User;
use App\Services\SplitFiscal\SplitFiscalBoard;
use App\Support\SplitFiscal\ExecutionOutcome;
use App\Support\SplitFiscal\SplitFiscalDisplay;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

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

it('copies every pipeline\'s executions as the API contract shapes them: redacted, xml omitted, outcome, reason and reference', function () {
    $this->travelTo('2026-12-02 12:30:00');
    DigibeeMonitorSession::factory()->create();

    // RF01 accepted: the ERP's queueing ACK. The NF-e XML carries a bare CPF.
    $nfe = ['cnpj'         => '12345678000190', 'order' => '10', 'invoiceNumber' => '5600', 'invoiceSerie' => '98', 'status' => 'Authorized',
        'invoiceAccessKey' => '31260361069373009755550010000279211902075473', 'xml' => '<nfeProc><dest><CPF>12345678909</CPF></dest></nfeProc>'];
    // RF01 refused (section 5, real PRD body, wrapped as the pipeline answers it).
    $refused = ['code' => 400, 'body' => json_encode(['success' => false, 'message' => 'Error processing incoming invoice X.',
        'details'                                               => [['message' => "Validation failed: \r\n -- Xml: XML not informed. Severity: Error"]]])];

    splitFiscalFakePlatform([
        'promoberp-nota-entrada' => [
            splitFiscalRecord('k-ok', 'promoberp-nota-entrada', $nfe + ['Authorization' => 'Basic c2VjcmV0'], ['code' => 200, 'body' => '{"success":true,"message":"Incoming invoices processed successfully"}']),
            splitFiscalRecord('k-400', 'promoberp-nota-entrada', ['status' => 'Canceled', 'xml' => ''] + $nfe, $refused),
        ],
        // RF04 refused by a business rule: the ERP's LIST shape, no code. And
        // the ACK refusal whose details only repeat the message.
        'promoberp-baixa-titulo' => [
            splitFiscalRecord('k-unable', 'promoberp-baixa-titulo', ['cnpj' => '', 'order' => '78', 'installment' => '002'],
                ['code' => 400, 'body' => json_encode(['success' => false, 'message' => 'Unable to process the received payment at this time.',
                    'details'                                    => [['message' => 'Unable to process the received payment at this time.']]])]),
            splitFiscalRecord('k-pago', 'promoberp-baixa-titulo', ['cnpj' => '12345678000190', 'order' => '77', 'installment' => '001', 'email' => 'fulano@leo.com.br'],
                [['type' => 'Error', 'area' => 'ERP', 'message' => 'Geral: Título já está pago.']]),
        ],
        // RF05: the ERP reports a FAILED processing; delivering it to SAP went fine.
        'promoberp-nota-entrada-retorno' => [
            splitFiscalRecord('k-ret', 'promoberp-nota-entrada-retorno',
                ['invoiceAccessKey' => '31260361069373009755550010000279211902075473', 'type' => 'Remessa', 'success' => false, 'message' => 'Pedido não encontrado'],
                ['code'             => 200, 'body' => '{"success":true}']),
        ],
    ]);

    $sync = app(SyncSplitFiscalExecutions::class)->handle(DigibeeBoard::SplitFiscal, SplitFiscalSync::TRIGGER_SCHEDULE);

    expect($sync->error)->toBeNull()->and($sync->fetched)->toBe(5);
    expect(SplitFiscalExecution::where('execution_key', 'k-unable')->value('detail'))->toBe('Unable to process the received payment at this time.');
    Http::assertSentCount(5); // one read per pipeline

    $ok = SplitFiscalExecution::where('execution_key', 'k-ok')->sole();
    expect($ok->outcome)->toBe(SplitFiscalOutcome::Success)
        ->and($ok->status_code)->toBe(200)
        ->and($ok->reference)->toBe('NF 5600-98 · pedido 10')
        // The main message, success or not.
        ->and($ok->detail)->toBe('Incoming invoices processed successfully')
        ->and($ok->elapsed_ms)->toBe(850)
        ->and($ok->request)->not->toContain('12345678909')->not->toContain('<nfeProc>')->toContain('[omitido: ')
        ->not->toContain('c2VjcmV0')->not->toContain('12345678000190');

    $refusedRow = SplitFiscalExecution::where('execution_key', 'k-400')->sole();
    expect($refusedRow->outcome)->toBe(SplitFiscalOutcome::Error)
        // The main message first, its details after it when they say more.
        ->and($refusedRow->detail)->toBe('Error processing incoming invoice X. — Validation failed: -- Xml: XML not informed.');

    $pago = SplitFiscalExecution::where('execution_key', 'k-pago')->sole();
    expect($pago->outcome)->toBe(SplitFiscalOutcome::Error)
        ->and($pago->detail)->toBe('Geral: Título já está pago.')
        ->and($pago->reference)->toBe('Pedido 77 · parcela 001')
        ->and($pago->request)->not->toContain('fulano@leo.com.br');

    $ret = SplitFiscalExecution::where('execution_key', 'k-ret')->sole();
    expect($ret->outcome)->toBe(SplitFiscalOutcome::Error)
        ->and($ret->detail)->toBe('Pedido não encontrado')
        ->and($ret->reference)->toBe('Chave 31260361069373009755550010000279211902075473');
});

it('upserts on the execution key and starts the next window where the last one ended', function () {
    DigibeeMonitorSession::factory()->create();
    $record = splitFiscalRecord('k-1', 'promoberp-nota-entrada', ['numeroNota' => '1'], ['code' => 200]);
    splitFiscalFakePlatform(['promoberp-nota-entrada' => [$record]]);

    $first = app(SyncSplitFiscalExecutions::class)->handle(DigibeeBoard::SplitFiscal, SplitFiscalSync::TRIGGER_SCHEDULE);
    $this->travel(5)->minutes();
    $second = app(SyncSplitFiscalExecutions::class)->handle(DigibeeBoard::SplitFiscal, SplitFiscalSync::TRIGGER_SCHEDULE);

    expect(SplitFiscalExecution::count())->toBe(1)
        ->and($second->window_from->equalTo($first->window_to->copy()->subMinutes(10)))->toBeTrue()
        ->and($first->window_from->equalTo($first->window_to->copy()->subHours(72)))->toBeTrue();
});

it('records a failed read without a session, tells the admins, and keeps the window', function () {
    splitFiscalFakePlatform([]);

    $sync = app(SyncSplitFiscalExecutions::class)->handle(DigibeeBoard::SplitFiscal, SplitFiscalSync::TRIGGER_SCHEDULE);

    expect($sync->error)->toContain('Sessão da Digibee expirada')
        ->and(SplitFiscalSync::lastSucceeded(DigibeeBoard::SplitFiscal))->toBeNull();
    Http::assertNothingSent();
});

it('runs from the schedule command', function () {
    DigibeeMonitorSession::factory()->create();
    splitFiscalFakePlatform([]);

    $this->artisan('split-fiscal:sync')->assertSuccessful();

    expect(SplitFiscalSync::lastSucceeded(DigibeeBoard::SplitFiscal))->not->toBeNull();
});

it('reads an outcome without a code from the answer itself', function () {
    $open = fn (string $json) => ExecutionOutcome::open($json);

    expect(ExecutionOutcome::outcome(null, $open('{"success":false}')))->toBe(SplitFiscalOutcome::Error)
        ->and(ExecutionOutcome::outcome(null, $open('{"success":true,"message":"Payments processed successfully"}')))->toBe(SplitFiscalOutcome::Success)
        ->and(ExecutionOutcome::outcome(null, $open('{"body":"{\"success\":false}"}')))->toBe(SplitFiscalOutcome::Error)
        ->and(ExecutionOutcome::outcome(null, $open('[{"type":"Error","message":"x"}]')))->toBe(SplitFiscalOutcome::Error)
        ->and(ExecutionOutcome::outcome(null, 'texto'))->toBe(SplitFiscalOutcome::Unknown)
        ->and(ExecutionOutcome::outcome(404, null))->toBe(SplitFiscalOutcome::Error)
        // A return whose processing succeeded, delivered with no verdict of SAP's own.
        ->and(ExecutionOutcome::outcome(null, null, $open('{"success":true}'), 'retorno'))->toBe(SplitFiscalOutcome::Success)
        // References: the first complete template; a masked value does not count.
        ->and(ExecutionOutcome::reference($open('{"body":"{\"invoiceNumber\":\"12\",\"invoiceSerie\":\"1\"}"}'), null, ['NF {invoiceNumber}-{invoiceSerie} · pedido {order}', 'NF {invoiceNumber}-{invoiceSerie}']))->toBe('NF 12-1')
        ->and(ExecutionOutcome::reference($open('{"order":"[redacted]"}'), null, ['Pedido {order}']))->toBeNull()
        // A message naming its note belongs to one family across notes.
        ->and(ExecutionOutcome::family('Error processing incoming invoice 31260361069373009755550010000279211902075473.'))->toBe('Error processing incoming invoice ….')
        ->and(ExecutionOutcome::family('Geral: Nota fiscal já importada! Nota: 5600-98'))->toBe('Geral: Nota fiscal já importada! Nota: …');
});

it('re-derives what an older version stored: the main message, the reference, the xml', function () {
    // As the first version left it in production (2026-12-02): a bare
    // reference, no message, the NF-e XML kept, and the ERP's error list
    // inside a wrapper under a key the first rules did not look in.
    $row = SplitFiscalExecution::create([
        'execution_key' => 'k-old', 'pipeline' => 'promoberp-nota-servico-status', 'executed_at' => now()->subDay(),
        'outcome'       => 'error', 'reference' => '6218', 'detail' => null,
        'request'       => json_encode(['cnpj' => '[redacted]', 'order' => '5512', 'invoiceNumber' => '6218', 'invoiceSerie' => '98', 'xml' => 'MTIzNDU2Nzg5MDkgUnVhIFg=']),
        'response'      => json_encode(['message' => 'Erro na atualização do pedido', 'error' => ['code' => 400, 'body' => [['type' => 'Error', 'area' => 'ERP', 'message' => 'Geral: Nota fiscal já importada! Nota: 6218-98']]]]),
    ]);

    $this->artisan('split-fiscal:rederive')->assertSuccessful();

    $row->refresh();
    expect($row->outcome)->toBe(SplitFiscalOutcome::Error)
        ->and($row->detail)->toBe('Erro na atualização do pedido — Geral: Nota fiscal já importada! Nota: 6218-98')
        ->and($row->status_code)->toBe(400)
        ->and($row->reference)->toBe('NF 6218-98 · pedido 5512')
        ->and($row->request)->not->toContain('MTIzNDU2Nzg5MDkgUnVhIFg=')->toContain('[omitido: 24 caracteres]');

    // Running it again changes nothing.
    expect(app(RederiveSplitFiscalExecutions::class)->handle(DigibeeBoard::SplitFiscal))->toBe(0);
});

it('joins the generic message with the ERP\'s cause, as production answers', function () {
    // The real shape, pasted by the user on 2026-12-02.
    $answer = ExecutionOutcome::open(json_encode([
        'message' => 'Erro na atualização do pedido',
        'error'   => ['code' => 400, 'body' => [['type' => 'Error', 'area' => 'ERP', 'message' => 'Geral: Nota fiscal já importada! Nota: 6218-98']]],
    ]));

    expect(ExecutionOutcome::code($answer))->toBe(400)
        ->and(ExecutionOutcome::outcome(null, $answer))->toBe(SplitFiscalOutcome::Error)
        ->and(ExecutionOutcome::detail(SplitFiscalOutcome::Error, $answer))->toBe('Erro na atualização do pedido — Geral: Nota fiscal já importada! Nota: 6218-98')
        ->and(ExecutionOutcome::family('Erro na atualização do pedido — Geral: Nota fiscal já importada! Nota: 6218-98'))->toBe('Erro na atualização do pedido — Geral: Nota fiscal já importada! Nota: …');
});

it('finds the main message and the code under any wrapper', function () {
    $open = fn (string $json) => ExecutionOutcome::open($json);

    $wrapped = $open('{"statusCode":400,"payload":{"success":false,"message":"Unable to process the received payment at this time."}}');

    expect(ExecutionOutcome::code($wrapped))->toBe(400)
        ->and(ExecutionOutcome::outcome(null, $wrapped))->toBe(SplitFiscalOutcome::Error)
        ->and(ExecutionOutcome::detail(SplitFiscalOutcome::Error, $wrapped))->toBe('Unable to process the received payment at this time.')
        ->and(ExecutionOutcome::detail(SplitFiscalOutcome::Error, $open('{"error":"Read timed out"}')))->toBe('Read timed out');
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
        ->assertJsonPath('updatableSlots.1.id', 'split-fiscal-feed')
        ->assertJsonPath('updatableSlots.2.id', 'split-fiscal-processes');

    // Someone else, on the magic link, two seconds later: refused, no read.
    auth()->logout();
    $this->travel(2)->seconds();
    $this->postJson(route('public.split-fiscal.refresh', $link->token))
        ->assertOk()->assertJson(['type' => 'warning'])
        ->assertJsonPath('message', fn (string $m) => str_contains($m, 'Aguarde'));

    expect(SplitFiscalSync::count())->toBe(1)
        ->and(RefreshSplitFiscalBoard::cooldownUntil(DigibeeBoard::SplitFiscal))->not->toBeNull();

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
        'request'       => '{"invoiceNumber":"4242"}', 'response' => '{"code":500}', 'detail' => 'Geral: Nota fiscal já importada! Nota: 4242-1',
    ]);
    // The cards count from the rollup, which the sync keeps.
    app(RollUpSplitFiscalExecutions::class)->rebuild(DigibeeBoard::SplitFiscal);

    $this->actingAs(splitFiscalMember())->get(route('split-fiscal.index'))->assertOk()
        ->assertSee('Split Fiscal')
        ->assertSee('Nota fiscal de entrada (remessa)')
        ->assertSee('Nota fiscal de serviço (NFS-e)')
        ->assertSee('Baixa de título')
        // The ERP's own words, in the card and on the row.
        ->assertSee('Principais erros')
        ->assertSee('Geral: Nota fiscal já importada! Nota: 4242-1')
        // A return that never ran is said out loud, not drawn as a quiet zero.
        ->assertSee('não devolveu nenhum resultado')
        ->assertSee('promoberp-nota-servico-status-retorno')
        ->assertSee('NF-4242')
        ->assertSee('Ver envio e resposta')
        ->assertSee('Atualizar agora')
        // Filtering lands back on the filters, not at the top of the page.
        ->assertSee('#ultimas-execucoes', false)
        // The order the user asked for: the systems and the numbers, then the
        // filters and the feed, then the process cards.
        ->assertSeeInOrder(['execuções intermediadas', 'Taxa de sucesso', 'Últimas execuções', 'Ver envio e resposta', 'Processos', 'Principais erros', 'Atividade'])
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

it('pages the feed by cursor, a page link swapping only the feed', function () {
    // REF-01 is the newest; 30 rows are two pages of 25.
    foreach (range(1, 30) as $i) {
        SplitFiscalExecution::create(['execution_key' => "k-{$i}", 'pipeline' => 'promoberp-nota-entrada', 'executed_at' => now()->subMinutes($i), 'outcome' => 'success', 'reference' => sprintf('REF-%02d', $i)]);
    }
    $user = splitFiscalMember();

    // A JSON request of the board's own URL answers the feed alone: the cards
    // and the chart are not drawn again for a page.
    $first = $this->actingAs($user)->getJson(route('split-fiscal.index', ['status' => 'success']))->assertOk()
        ->assertJsonCount(1, 'updatableSlots')
        ->assertJsonPath('updatableSlots.0.id', 'split-fiscal-feed')
        ->json('updatableSlots.0.content');

    expect($first)->toContain('REF-01')->toContain('REF-25')->not->toContain('REF-26')
        ->toContain('data-ak-slot-link')
        ->not->toContain('Página')
        // Where "Página N" was, the span the page holds, oldest first.
        ->toContain(SplitFiscalDisplay::local(now()->subMinutes(25), 'd/m H:i:s') . ' – ' . SplitFiscalDisplay::local(now()->subMinute(), 'H:i:s'));

    preg_match('/href="([^"]*cursor=[^"]*)"[^>]*data-ak-slot-link/', $first, $next);
    $next = html_entity_decode($next[1]);
    // The filters and the way back to them travel with the page.
    expect($next)->toContain('status=success')->toEndWith('#ultimas-execucoes');

    // A row the sync inserts meanwhile does not push one back onto the next page.
    SplitFiscalExecution::create(['execution_key' => 'k-new', 'pipeline' => 'promoberp-nota-entrada', 'executed_at' => now(), 'outcome' => 'success', 'reference' => 'REF-NEW']);

    $second = $this->actingAs($user)->getJson($next)->assertOk()->json('updatableSlots.0.content');

    expect($second)->toContain('REF-26')->toContain('REF-30')
        ->not->toContain('REF-25')->not->toContain('REF-NEW')
        ->toContain('Mais recentes')->not->toContain('Mais antigas');

    // And back: the 25 rows before it, the new one still waiting above them.
    preg_match('/href="([^"]*cursor=[^"]*)"[^>]*data-ak-slot-link/', $second, $previous);
    $back = $this->actingAs($user)->getJson(html_entity_decode($previous[1]))->assertOk()->json('updatableSlots.0.content');

    expect($back)->toContain('REF-01')->toContain('REF-25')->not->toContain('REF-26')->not->toContain('REF-NEW')
        ->toContain('Mais recentes');

    // The same URL opened in a tab is the whole board.
    $this->actingAs($user)->get($next)->assertOk()->assertSee('REF-26')->assertSee('Atividade');
});

it('pages without a gap or a repeat through executions of the same second', function () {
    // VTEX writes ~2 a second: ties on executed_at are the common case, and
    // only the id orders them.
    foreach (range(1, 60) as $i) {
        SplitFiscalExecution::create(['execution_key' => "k-{$i}", 'pipeline' => 'promoberp-nota-entrada', 'executed_at' => $i <= 30 ? '2026-12-02 12:00:00' : '2026-12-02 11:59:59', 'outcome' => 'success', 'reference' => sprintf('TIE-%02d', $i)]);
    }
    $this->travelTo('2026-12-02 12:30:00');
    $user = splitFiscalMember();

    $seen = [];
    $url = route('split-fiscal.index');

    while ($url !== null) {
        $content = $this->actingAs($user)->getJson($url)->assertOk()->json('updatableSlots.0.content');
        preg_match_all('/TIE-\d\d/', $content, $references);
        $seen = [...$seen, ...array_unique($references[0])];
        $url = preg_match('/href="([^"]*cursor=[^"]*)"[^>]*data-ak-slot-link[^>]*>\s*Mais antigas/', $content, $next) ? html_entity_decode($next[1]) : null;
    }

    sort($seen);
    expect($seen)->toBe(array_map(fn ($i) => sprintf('TIE-%02d', $i), range(1, 60)));
});

it('shows the first page for a cursor it did not write, never a 500', function () {
    SplitFiscalExecution::create(['execution_key' => 'k-1', 'pipeline' => 'promoberp-nota-entrada', 'executed_at' => now()->subMinute(), 'outcome' => 'success', 'reference' => 'REF-ONLY']);
    $user = splitFiscalMember();
    $encode = fn (mixed $value) => rtrim(strtr(base64_encode(json_encode($value)), '+/', '-_'), '=');

    foreach ([
        'no id'          => $encode(['executed_at' => '2026-12-02 12:00:00', '_pointsToNextItems' => true]),
        'not a date'     => $encode(['executed_at' => 'not-a-date', 'id' => 5, '_pointsToNextItems' => true]),
        'rolled over'    => $encode(['executed_at' => '2026-02-30 12:00:00', 'id' => 5, '_pointsToNextItems' => true]),
        'array'          => $encode(['executed_at' => ['x'], 'id' => 5, '_pointsToNextItems' => true]),
        'id as text'     => $encode(['executed_at' => '2026-12-02 12:00:00', 'id' => '5 or 1=1', '_pointsToNextItems' => true]),
        'direction text' => $encode(['executed_at' => '2026-12-02 12:00:00', 'id' => 5, '_pointsToNextItems' => 'yes']),
        'extra column'   => $encode(['executed_at' => '2026-12-02 12:00:00', 'id' => 5, 'outcome' => 'x', '_pointsToNextItems' => true]),
        'not json'       => 'abc',
    ] as $label => $cursor) {
        $this->actingAs($user)->get(route('split-fiscal.index', ['cursor' => $cursor]))
            ->assertOk()->assertSee('REF-ONLY');
    }

    // The magic link, which anyone holding it can open.
    PublicLink::generate(PublicLink::SPLIT_FISCAL, User::factory()->admin()->create());
    auth()->logout();
    $this->get(route('public.split-fiscal', ['token' => PublicLink::for(PublicLink::SPLIT_FISCAL)->token, 'cursor' => $encode(['executed_at' => 'x', '_pointsToNextItems' => true])]))
        ->assertOk()->assertSee('REF-ONLY');
});

it('counts the activity chart per bucket, in the display timezone', function () {
    $this->travelTo('2026-12-02 12:30:00');
    // 24 h back is 09:30 in São Paulo, so the first hourly bucket opens at
    // 09:00 local (12:00 UTC) and the last at 09:00 local today.
    foreach ([
        ['k-0', '2026-12-01 12:20:00', 'success'], // before the period
        ['k-1', '2026-12-01 12:45:00', 'success'], // first bucket
        ['k-2', '2026-12-02 11:10:00', 'success'], // 08:00 local
        ['k-3', '2026-12-02 11:50:00', 'error'],   // 08:00 local
        ['k-4', '2026-12-02 12:05:00', 'error'],   // 09:00 local, the last
    ] as [$key, $at, $outcome]) {
        SplitFiscalExecution::create(['execution_key' => $key, 'pipeline' => 'promoberp-nota-entrada', 'executed_at' => $at, 'outcome' => $outcome]);
    }

    app(RollUpSplitFiscalExecutions::class)->rebuild(DigibeeBoard::SplitFiscal);

    $activity = (new SplitFiscalBoard(DigibeeBoard::SplitFiscal))->activity();
    $buckets = $activity['buckets'];

    expect($buckets)->toHaveCount(25)
        ->and($buckets[0]['at']->format('d/m H:i'))->toBe('01/12 09:00')
        ->and($buckets[0]['total'])->toBe(1)
        ->and($buckets[23]['at']->format('d/m H:i'))->toBe('02/12 08:00')
        ->and([$buckets[23]['success'], $buckets[23]['error'], $buckets[23]['total']])->toBe([1, 1, 2])
        ->and([$buckets[24]['error'], $buckets[24]['total']])->toBe([1, 1])
        ->and(array_sum(array_column($buckets, 'total')))->toBe(4)
        ->and($activity['max'])->toBe(2);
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
        ->assertJsonCount(3, 'updatableSlots');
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
    // A page of the feed on the magic link is the feed alone, too.
    $this->getJson(route('public.split-fiscal', $token))->assertOk()
        ->assertJsonCount(1, 'updatableSlots')
        ->assertJsonPath('updatableSlots.0.id', 'split-fiscal-feed');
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

it('re-redacts what the old redactor stored, in rows and in files', function () {
    Storage::fake('local');
    $row = SplitFiscalExecution::create([
        'execution_key' => 'k-leak', 'pipeline' => 'promoberp-nota-entrada', 'executed_at' => now()->subDay(), 'outcome' => 'error',
        'request'       => json_encode(['accessToken' => 'S3CR3Tvalue42', 'invoiceAccessKey' => '35201234567890123456789012345678901234567890']),
        'response'      => json_encode(['message' => 'ok']),
    ]);
    Storage::disk('local')->put('digibee-logs/reports/' . fake()->uuid() . '.json', '{"clientSecret":"S3CR3Tvalue42"}');
    Storage::disk('local')->put(config('services.digibee.stream_capture.dir') . '/2026-12-04/1-a.json', '{"text":"apikey: S3CR3Tvalue42"}');
    $untouched = $row->refresh()->updated_at;

    $this->travel(5)->minutes();
    (require database_path('migrations/2026_12_05_114013_reapply_log_redaction_to_stored_payloads.php'))->up();

    $row->refresh();
    expect($row->request)->not->toContain('S3CR3Tvalue42')->toContain('35201234567890123456789012345678901234567890')
        ->and($row->response)->toBe(json_encode(['message' => 'ok']))
        ->and($row->updated_at->equalTo($untouched))->toBeTrue();

    foreach (Storage::disk('local')->allFiles() as $file) {
        expect(Storage::disk('local')->get($file))->not->toContain('S3CR3Tvalue42');
    }
});
