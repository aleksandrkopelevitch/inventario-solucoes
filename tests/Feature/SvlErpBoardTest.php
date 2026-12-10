<?php

use App\Actions\SplitFiscal\RederiveSplitFiscalExecutions;
use App\Actions\SplitFiscal\RefreshSplitFiscalBoard;
use App\Actions\SplitFiscal\SyncSplitFiscalExecutions;
use App\Enums\AccessLevel;
use App\Enums\AccessModule;
use App\Enums\DigibeeBoard;
use App\Enums\SplitFiscalOutcome;
use App\Enums\UserRole;
use App\Models\DigibeeMonitorSession;
use App\Models\SplitFiscalExecution;
use App\Models\SplitFiscalSync;
use App\Models\User;
use App\Support\SplitFiscal\SplitFiscalFlows;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    config(['services.digibee.monitor.endpoint' => 'https://core.example.test']);
    Http::preventStrayRequests();
    Mail::fake();
});

/** The SAP.Api's SOAP envelope, padded the way it really arrives. */
function svlErpEnvelope(string $rfc, string $partner, string $inner): string
{
    return "<soapenv:Envelope xmlns:soapenv='http://schemas.xmlsoap.org/soap/envelope/' xmlns:urn='urn:sap-com:document:sap:rfc:functions'>\n"
        . "                          <soapenv:Header>\n                <PARTNER_ID>{$partner}</PARTNER_ID>\n             </soapenv:Header>\n"
        . "                          <soapenv:Body>\n                 <urn:{$rfc}>{$inner}</urn:{$rfc}>\n             </soapenv:Body>\n</soapenv:Envelope>";
}

/** The RFC's answer envelope, as the pipeline returns it. */
function svlErpAnswer(string $rfc, string $inner): string
{
    return "<soap:Envelope xmlns:soap=\"http://schemas.xmlsoap.org/soap/envelope/\">\n  <soap:Header>\n    <PARTNER_ID>1048</PARTNER_ID>\n  </soap:Header>\n"
        . "  <soap:Body>\n    <{$rfc}.Response xmlns=\"urn:sap-com:document:sap:rfc:functions\">\n{$inner}\n    </{$rfc}.Response>\n  </soap:Body>\n</soap:Envelope>\n";
}

function svlErpOrder(string $partner = '1048', string $vbeln = ''): string
{
    return "\n  <I_ZFLTB013>\n  <I_VBELN>{$vbeln}</I_VBELN>\n  <PURCH_NO_C>40104122</PURCH_NO_C>\n  <SALES_OFF>{$partner}</SALES_OFF>\n  <SOLD>1000549712</SOLD>\n</I_ZFLTB013>\n"
        . "  <I_ZFLTB010>\n    <CITY>SAO PAULO</CITY>\n    <STREET>AVENIDA BOTURUSSU</STREET>\n    <HOUSE_NO>1623</HOUSE_NO>\n    <POSTL_COD1>03802-010</POSTL_COD1>\n  </I_ZFLTB010>\n"
        . "  <I_ZFLTB015>\n    <item>\n      <MATERIAL>000000000005048067</MATERIAL>\n      <TARGET_QTY>1.0</TARGET_QTY>\n    </item>\n  </I_ZFLTB015>\n";
}

/** An execution record as the Executions route answers it. */
function svlErpRecord(string $key, string $pipeline, string $requestXml, array $response, string $at = '2026-12-10T12:00:00Z'): array
{
    return ['timestamp' => $at, 'attributes' => [
        'pipeline.name'             => $pipeline,
        'pipeline.version'          => '1.53',
        'pipeline.key'              => $key,
        'execution.elapsed_time_ms' => 2448,
        'payload.request'           => json_encode(['body' => $requestXml, 'form' => [], 'headers' => [
            'X-Forwarded-For' => '34.39.139.219, 10.158.1.211', 'Authorization' => 'Basic c2VjcmV0', 'x-svl-correlation-id' => 'c4a79be8',
        ], 'method' => 'POST']),
        'payload.response' => json_encode($response),
    ]];
}

function svlErpFakePlatform(array $byPipeline): void
{
    Http::fake(['core.example.test/monitor/api/v1/executions*' => function (Request $request) use ($byPipeline) {
        $pipeline = json_decode($request->body(), true)['filters']['pipelineName'] ?? null;

        return Http::response(['data' => $byPipeline[$pipeline] ?? [], 'pagination' => ['hasNext' => false], 'total' => count($byPipeline[$pipeline] ?? [])]);
    }]);
}

function svlErpMember(): User
{
    $user = User::factory()->create(['role' => UserRole::Member->value]);

    foreach (AccessModule::cases() as $module) {
        $user->setAccessLevel($module, AccessLevel::None);
    }
    $user->save();

    return $user;
}

/** A created order, a refused one (no stock), a status change and a Digibee failure. */
function svlErpSampleSync(): SplitFiscalSync
{
    DigibeeMonitorSession::factory()->create();

    $echo = "      <I_ZFLTB015>\n        <item>\n          <MATERIAL>000000000005048067</MATERIAL>\n        </item>\n      </I_ZFLTB015>\n      <I_ZFLTB042>\n      </I_ZFLTB042>";

    svlErpFakePlatform([
        'zfl-cria-ordem-vendas' => [
            svlErpRecord('k-ok', 'zfl-cria-ordem-vendas', svlErpEnvelope('ZFL_CRIA_ORDEM_VENDAS', '1048', svlErpOrder()), ['code' => 200, 'body' => svlErpAnswer('ZFL_CRIA_ORDEM_VENDAS',
                "      <E_ERROR></E_ERROR>\n      <E_RESULTADO>OK</E_RESULTADO>\n      <E_STATUS_CREDITO>3</E_STATUS_CREDITO>\n      <E_T_MATNR_ERRO>\n      </E_T_MATNR_ERRO>\n      <E_VBELN>1926223477</E_VBELN>\n{$echo}")]),
            svlErpRecord('k-nok', 'zfl-cria-ordem-vendas', svlErpEnvelope('ZFL_CRIA_ORDEM_VENDAS', '1075', svlErpOrder('1075')), ['code' => 200, 'body' => svlErpAnswer('ZFL_CRIA_ORDEM_VENDAS',
                "      <E_ERROR>Material 000000000005048067 com estoque menor ou igual 0</E_ERROR>\n      <E_RESULTADO>NOK</E_RESULTADO>\n      <E_T_MATNR_ERRO>\n\t\t\t\t<item>000000000005048067</item>\n      </E_T_MATNR_ERRO>\n      <E_VBELN>\"\"</E_VBELN>\n{$echo}")]),
        ],
        // A partner store (2000+): served by Viasoft, answered in the same envelope.
        'zcav-cria-ordem-vendas' => [
            svlErpRecord('k-via', 'zcav-cria-ordem-vendas', svlErpEnvelope('ZCAV_CRIA_ORDEM_VENDAS', '2425', svlErpOrder('2425', '1926223999')), ['code' => 200, 'body' => svlErpAnswer('ZCAV_CRIA_ORDEM_VENDAS',
                "      <E_ERROR></E_ERROR>\n      <E_RESULTADO>OK</E_RESULTADO>\n      <E_VBELN>51234</E_VBELN>")]),
        ],
        'zfl-muda-status-ordem' => [
            svlErpRecord('k-status', 'zfl-muda-status-ordem', svlErpEnvelope('ZFL_MUDA_STATUS_ORDEM', '1081', '<REQUEST>  <I_VBELN>1926227233</I_VBELN>  <I_STATUS>A</I_STATUS>  <I_ATUALIZA>X</I_ATUALIZA></REQUEST>'),
                ['code' => 200, 'body' => svlErpAnswer('ZFL_MUDA_STATUS_ORDEM', '<E_ERROR></E_ERROR><E_RESULTADO>OK</E_RESULTADO><E_STATUS></E_STATUS>')]),
        ],
        'zfl-cancela-ordem-vendas' => [
            svlErpRecord('k-500', 'zfl-cancela-ordem-vendas', svlErpEnvelope('ZFL_CANCELA_ORDEM_VENDAS', '1093', '<REQUEST><I_VBELN>1926220799</I_VBELN><I_ABGRU>Z3</I_ABGRU></REQUEST>'),
                ['code' => 500, 'body' => json_encode(['error' => 'Read timed out', 'message' => 'An internal error has occurred.'])]),
        ],
    ]);

    return app(SyncSplitFiscalExecutions::class)->handle(DigibeeBoard::SvlErp, SplitFiscalSync::TRIGGER_SCHEDULE);
}

// ── the sync ────────────────────────────────────────────────────────────

it('reads the RFC envelopes: outcome from E_RESULTADO and E_ERROR, the ERP\'s message, the order as reference', function () {
    $this->travelTo('2026-12-10 12:30:00');

    $sync = svlErpSampleSync();

    expect($sync->error)->toBeNull()->and($sync->fetched)->toBe(5)->and($sync->board)->toBe(DigibeeBoard::SvlErp);
    Http::assertSentCount(4); // one read per pipeline, zcav included

    $ok = SplitFiscalExecution::where('execution_key', 'k-ok')->sole();
    expect($ok->outcome)->toBe(SplitFiscalOutcome::Success)
        ->and($ok->reference)->toBe('Pedido 40104122 · ordem 1926223477 · loja 1048')
        ->and($ok->detail)->toBeNull()
        ->and($ok->elapsed_ms)->toBe(2448);

    // An HTTP 200 that refuses the order: never green.
    $nok = SplitFiscalExecution::where('execution_key', 'k-nok')->sole();
    expect($nok->outcome)->toBe(SplitFiscalOutcome::Error)
        ->and($nok->status_code)->toBe(200)
        ->and($nok->detail)->toBe('Material 000000000005048067 com estoque menor ou igual 0')
        // `""` is how an empty order number comes back: not an order.
        ->and($nok->reference)->toBe('Pedido 40104122 · loja 1075');

    // Which ERP answered, from the store: up to 1999 SAP, 2000 on Viasoft.
    expect($ok->destination)->toBe('sap')
        ->and(SplitFiscalExecution::where('execution_key', 'k-via')->sole())
        ->destination->toBe('viasoft')
        ->outcome->toBe(SplitFiscalOutcome::Success)
        ->reference->toBe('Pedido 40104122 · ordem 51234 · loja 2425');

    expect(SplitFiscalExecution::where('execution_key', 'k-status')->sole())
        ->outcome->toBe(SplitFiscalOutcome::Success)
        ->reference->toBe('Ordem 1926227233 · status A · loja 1081');

    // Not an RFC envelope at all: read like any other board's answer.
    expect(SplitFiscalExecution::where('execution_key', 'k-500')->sole())
        ->outcome->toBe(SplitFiscalOutcome::Error)
        ->status_code->toBe(500)
        ->detail->toContain('An internal error has occurred.')
        ->reference->toBe('Ordem 1926220799 · motivo Z3 · loja 1093');
});

it('never stores the delivery address, the headers or the echoed tables, and keeps the XML compact', function () {
    svlErpSampleSync();

    $ok = SplitFiscalExecution::where('execution_key', 'k-ok')->sole();

    expect($ok->request)
        ->not->toContain('BOTURUSSU')->not->toContain('03802-010')->not->toContain('1623')
        ->toContain('<I_ZFLTB010>[omitido]</I_ZFLTB010>')
        ->not->toContain('34.39.139.219')->not->toContain('c2VjcmV0')->toContain('"headers":"[omitido]"')
        // The order itself stays, without the padding.
        ->toContain('<MATERIAL>000000000005048067</MATERIAL>')
        ->not->toContain('>   ');

    expect($ok->response)->not->toContain('I_ZFLTB015')->not->toContain('I_ZFLTB042')->toContain('<E_VBELN>1926223477</E_VBELN>');
});

it('keeps each board\'s window, lock and freshness apart', function () {
    $this->travelTo('2026-12-10 12:30:00');
    svlErpSampleSync();

    expect(SplitFiscalSync::lastSucceeded(DigibeeBoard::SvlErp))->not->toBeNull()
        ->and(SplitFiscalSync::lastSucceeded(DigibeeBoard::SplitFiscal))->toBeNull();

    // SVL ⇄ ERP's own first look-back (24 h), not Split Fiscal's 72.
    $run = SplitFiscalSync::lastSucceeded(DigibeeBoard::SvlErp);
    expect($run->window_from->diffInHours($run->window_to))->toEqual(24);

    // A lock on one board does not stop the other.
    $lock = cache()->lock('split-fiscal:sync', 60);
    $lock->get();
    expect(app(SyncSplitFiscalExecutions::class)->handle(DigibeeBoard::SvlErp, SplitFiscalSync::TRIGGER_SCHEDULE))->not->toBeNull()
        ->and(app(SyncSplitFiscalExecutions::class)->handle(DigibeeBoard::SplitFiscal, SplitFiscalSync::TRIGGER_SCHEDULE))->toBeNull();
    $lock->release();

    // Pressing "Atualizar agora" on one board leaves the other's button free.
    app(RefreshSplitFiscalBoard::class)->handle(DigibeeBoard::SvlErp, null);
    expect(RefreshSplitFiscalBoard::cooldownUntil(DigibeeBoard::SvlErp))->not->toBeNull()
        ->and(RefreshSplitFiscalBoard::cooldownUntil(DigibeeBoard::SplitFiscal))->toBeNull();
});

it('runs from the board command, and the old Split Fiscal name still works', function () {
    DigibeeMonitorSession::factory()->create();
    svlErpFakePlatform([]);

    $this->artisan('digibee-board:sync', ['board' => 'svl-erp'])->assertSuccessful();
    $this->artisan('digibee-board:sync', ['board' => 'nope'])->assertFailed();
    $this->artisan('split-fiscal:sync')->assertSuccessful();

    expect(SplitFiscalSync::where('board', 'svl-erp')->count())->toBe(1)
        ->and(SplitFiscalSync::where('board', 'split-fiscal')->count())->toBe(1);
});

it('re-derives one board without touching the other', function () {
    svlErpSampleSync();
    SplitFiscalExecution::where('execution_key', 'k-nok')->update(['outcome' => 'unknown', 'detail' => null]);

    SplitFiscalExecution::where('execution_key', 'k-via')->update(['destination' => null]);

    expect(app(RederiveSplitFiscalExecutions::class)->handle(DigibeeBoard::SplitFiscal))->toBe(0)
        ->and(app(RederiveSplitFiscalExecutions::class)->handle(DigibeeBoard::SvlErp))->toBe(2)
        ->and(app(RederiveSplitFiscalExecutions::class)->handle(DigibeeBoard::SvlErp))->toBe(0)
        ->and(SplitFiscalExecution::where('execution_key', 'k-via')->value('destination'))->toBe('viasoft')
        ->and(SplitFiscalExecution::where('execution_key', 'k-nok')->value('detail'))->toBe('Material 000000000005048067 com estoque menor ou igual 0');
});

it('lists five pipelines at most, each on one board only', function () {
    $svl = SplitFiscalFlows::pipelines(DigibeeBoard::SvlErp);

    expect($svl)->toContain('zfl-cria-ordem-vendas', 'zcav-cria-ordem-vendas')
        ->and(count($svl))->toBeLessThanOrEqual(5)
        ->and(array_intersect($svl, SplitFiscalFlows::pipelines(DigibeeBoard::SplitFiscal)))->toBe([])
        ->and(SplitFiscalFlows::boardOf('zcav-cria-ordem-vendas'))->toBe(DigibeeBoard::SvlErp);
});

// ── the screen ──────────────────────────────────────────────────────────

it('shows the board to any account: systems, processes, the feed with the ERP\'s message', function () {
    $this->travelTo('2026-12-10 12:30:00');
    svlErpSampleSync();

    $this->actingAs(svlErpMember())->get(route('svl-erp.index'))
        ->assertOk()
        ->assertSee('SVL ⇄ ERP')
        ->assertSee('Criação da ordem de venda')
        ->assertSee('zcav-cria-ordem-vendas')
        ->assertSee('Material 000000000005048067 com estoque menor ou igual 0')
        ->assertSee('Pedido 40104122 · ordem 1926223477 · loja 1048')
        ->assertSee('Pedido, ordem, loja ou erro…')
        // No magic link for this board.
        ->assertDontSee('Compartilhar');

    $this->get(route('svl-erp.index', ['status' => 'error', 'process' => 'cria-ordem']))
        ->assertOk()->assertSee('com estoque menor ou igual 0')->assertDontSee('1926223477 · loja 1048');

    // Who is who: the ERP block and the cards split the calls by destination,
    // and the feed filters by it.
    $this->get(route('svl-erp.index'))
        ->assertSee('lojas Leo (até 1999)')->assertSee('lojas parceiras (2000+)')
        ->assertSee('Todos os destinos')
        ->assertSee('aria-label="Viasoft"', false);

    $this->get(route('svl-erp.index', ['destination' => 'viasoft']))
        ->assertOk()->assertSee('ordem 51234 · loja 2425')->assertDontSee('ordem 1926223477 · loja 1048');

    $this->getJson(route('svl-erp.index', ['destination' => 'promob']))->assertUnprocessable();
    $this->getJson(route('split-fiscal.index', ['destination' => 'sap']))->assertUnprocessable();

    // A process of the other board is not a valid filter here.
    $this->getJson(route('svl-erp.index', ['process' => 'nota-entrada']))->assertUnprocessable();
});

it('opens the stored payloads indented, and never another board\'s', function () {
    svlErpSampleSync();
    $nok = SplitFiscalExecution::where('execution_key', 'k-nok')->sole();
    $other = SplitFiscalExecution::create(['execution_key' => 'k-sf', 'pipeline' => 'promoberp-nota-entrada', 'executed_at' => now(), 'outcome' => 'success', 'request' => '{}']);

    $this->actingAs(svlErpMember());

    $content = $this->getJson(route('svl-erp.executions.show', $nok))->assertOk()->json('content');
    expect($content)
        ->toContain('Material 000000000005048067 com estoque menor ou igual 0')
        ->toContain('── body ──')
        ->toContain("\n  &lt;soap:Body&gt;")
        ->toContain('o endereço de entrega');

    $viasoft = $this->getJson(route('svl-erp.executions.show', SplitFiscalExecution::where('execution_key', 'k-via')->sole()))->assertOk()->json('content');
    expect($viasoft)->toContain('a Viasoft devolveu à Digibee')->toContain('lojas parceiras (2000+)');

    $this->getJson(route('svl-erp.executions.show', $other))->assertNotFound();
    $this->getJson(route('split-fiscal.executions.show', $nok))->assertNotFound();
});

it('answers the poll only once a newer read of THIS board has finished', function () {
    svlErpSampleSync();
    $version = SplitFiscalSync::lastSucceeded(DigibeeBoard::SvlErp)->id;

    $this->actingAs(svlErpMember());
    $this->getJson(route('svl-erp.board', ['v' => $version]))->assertOk()->assertExactJson([]);

    // Split Fiscal reading again does not wake this board up.
    SplitFiscalSync::create(['board' => DigibeeBoard::SplitFiscal, 'trigger' => 'schedule', 'window_from' => now(), 'window_to' => now(), 'started_at' => now(), 'finished_at' => now()]);
    $this->getJson(route('svl-erp.board', ['v' => $version]))->assertOk()->assertExactJson([]);

    $this->getJson(route('svl-erp.board', ['v' => $version - 1]))->assertOk()->assertJsonPath('updatableSlots.0.id', 'split-fiscal-board');
});

it('puts both boards under "Monitoramento Digibee" in the rail and the drawer', function () {
    $response = $this->actingAs(svlErpMember())->get(route('svl-erp.index'))->assertOk();

    $response->assertSee('Monitoramento Digibee')
        ->assertSee(route('split-fiscal.index'), false)
        ->assertSee(route('svl-erp.index'), false)
        ->assertSee('aria-current="page"', false);

    expect(substr_count($response->getContent(), 'href="' . route('svl-erp.index') . '"'))->toBeGreaterThanOrEqual(2);
});

it('prunes each board by its own retention', function () {
    $this->travelTo('2026-12-10 12:00:00');
    $make = fn (string $key, string $pipeline, int $days) => SplitFiscalExecution::create([
        'execution_key' => $key, 'pipeline' => $pipeline, 'executed_at' => now()->subDays($days), 'outcome' => 'success',
    ]);

    $make('svl-8', 'zfl-muda-status-ordem', 8);   // past SVL ⇄ ERP's 7 days
    $make('svl-6', 'zfl-muda-status-ordem', 6);
    $make('sf-8', 'promoberp-nota-entrada', 8);   // within Split Fiscal's 10
    $make('gone-11', 'pipeline-removida', 11);    // no board lists it, past the longest

    $this->artisan('model:prune', ['--model' => [SplitFiscalExecution::class]])->assertSuccessful();

    expect(SplitFiscalExecution::orderBy('execution_key')->pluck('execution_key')->all())->toBe(['sf-8', 'svl-6']);
});
