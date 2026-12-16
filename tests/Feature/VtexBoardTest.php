<?php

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

/** An execution record as the Executions route answers it; the payloads as production logged them (2026-12-11). */
function vtexRecord(string $key, string $pipeline, array $request, array $response, string $at = '2026-12-11T11:00:00Z'): array
{
    return ['timestamp' => $at, 'attributes' => [
        'pipeline.name'             => $pipeline,
        'pipeline.version'          => '1.6',
        'pipeline.key'              => $key,
        'execution.elapsed_time_ms' => 404,
        'payload.request'           => json_encode($request),
        'payload.response'          => json_encode($response),
    ]];
}

/** A REST trigger's request: the body, and headers the board never keeps. */
function vtexRest(array $body): array
{
    return ['body' => $body, 'headers' => ['X-Forwarded-For' => '52.67.245.111, 10.158.0.192', 'SAP-PASSPORT' => '2A54482A0300E6'], 'method' => 'POST'];
}

function vtexSampleSync(): SplitFiscalSync
{
    DigibeeMonitorSession::factory()->create();

    $byPipeline = [
        'webhook-pedido-vtex' => [
            vtexRecord('v-hook', 'webhook-pedido-vtex', vtexRest(['OrderId' => '1682680505916-01', 'State' => 'payment-pending']),
                ['message'                                                  => 'Pedido enviar para o evento de processamento', 'order' => ['OrderId' => '1682680505916-01']]),
        ],
        'evt-pedido-vtex-sap' => [
            vtexRecord('v-order', 'evt-pedido-vtex-sap', ['OrderId' => '1682670505914-01', 'State' => 'ready-for-handling'], ['total' => 1, 'success' => 1, 'failed' => 0]),
            vtexRecord('v-order-bad', 'evt-pedido-vtex-sap', ['OrderId' => '1682670505999-01', 'State' => 'ready-for-handling'], ['total' => 2, 'success' => 1, 'failed' => 1]),
        ],
        'api-atualiza-pedido-sap-vtex' => [
            vtexRecord('v-update', 'api-atualiza-pedido-sap-vtex', vtexRest(['idPedidoFilho' => '504376-11', 'status' => 'CANCELED']),
                ['message'                                                                   => 'Erro na atualização do pedido', 'error' => ['code' => 400, 'etapa' => 'validacao payload SAP', 'body' => ['orderId: obrigatorio, deve conter o numero do pedido -> ']]]),
        ],
        'webhook-clientes-vtex' => [
            vtexRecord('v-client', 'webhook-clientes-vtex', vtexRest(['id' => '270f502e-d46e-4a95-9b1d-6d90574c3102', 'firstName' => 'GABRIEL']), ['mensagem' => 'Recebido com Sucesso!']),
        ],
        'api-consulta-cliente-vtext-bq' => [
            vtexRecord('v-bq', 'api-consulta-cliente-vtext-bq', vtexRest(['document' => '36386664801']),
                ['code'                                                              => 404, 'found' => false, 'reason' => 'NAO_LOCALIZADO', 'message' => 'Cliente não localizado', 'document' => '36386664801']),
        ],
        'api-integra-estoque-preco' => [
            vtexRecord('v-batch', 'api-integra-estoque-preco', vtexRest(['stockList' => [
                ['SKU' => '5001436', 'partnerId' => '1003', 'quantity' => '22.000', 'price' => '110.900', 'warehouseId' => '0001'],
                ['SKU' => '5007781', 'partnerId' => '1003', 'quantity' => '115.000', 'price' => '95.900', 'warehouseId' => '0001'],
            ]]), ['resumo' => ['total' => 15, 'success' => 15, 'failed' => 0]]),
        ],
        'evt-send-estoque-vtex' => [
            vtexRecord('v-stock', 'evt-send-estoque-vtex', ['SKU' => '5059525', 'warehouseId' => '1006', 'quantity' => '3.000'], ['data' => [], 'updateCount' => 1]),
        ],
        'evt-send-preco-vtex' => [
            vtexRecord('v-price', 'evt-send-preco-vtex', [
                'SKU'    => '5118528', 'partnerId' => '1001', 'price' => '439.900', 'totalCost' => '439.900 ',
                '_delta' => ['key' => '5118528|1001', 'valor' => ['price' => '439.900', 'totalCost' => '439.900 ']],
            ], ['data' => [], 'updateCount' => 1]),
            // An answer none of the shapes recognises: never painted green.
            vtexRecord('v-price-mute', 'evt-send-preco-vtex', ['SKU' => '5118529', 'partnerId' => '1001', 'price' => '9.900'], ['data' => []]),
        ],
    ];

    Http::fake(['core.example.test/monitor/api/v1/executions*' => function (Request $request) use ($byPipeline) {
        $pipeline = json_decode($request->body(), true)['filters']['pipelineName'] ?? null;

        return Http::response(['data' => $byPipeline[$pipeline] ?? [], 'pagination' => ['hasNext' => false], 'total' => count($byPipeline[$pipeline] ?? [])]);
    }]);

    return app(SyncSplitFiscalExecutions::class)->handle(DigibeeBoard::Vtex, SplitFiscalSync::TRIGGER_SCHEDULE);
}

function vtexMember(): User
{
    $user = User::factory()->create(['role' => UserRole::Member->value]);

    foreach (AccessModule::cases() as $module) {
        $user->setAccessLevel($module, AccessLevel::None);
    }
    $user->save();

    return $user;
}

function vtexRow(string $key): SplitFiscalExecution
{
    return SplitFiscalExecution::where('execution_key', $key)->sole();
}

it('lists every vtex-2026 pipeline plus the SAP batch, on this board only', function () {
    $pipelines = SplitFiscalFlows::pipelines(DigibeeBoard::Vtex);

    expect($pipelines)->toEqualCanonicalizing([
        'webhook-pedido-vtex', 'evt-pedido-vtex-sap', 'api-atualiza-pedido-sap-vtex',
        'webhook-clientes-vtex', 'api-consulta-cliente-vtext-bq',
        'api-integra-estoque-preco', 'evt-send-estoque-vtex', 'evt-send-preco-vtex',
    ])
        ->and(array_intersect($pipelines, SplitFiscalFlows::pipelines(DigibeeBoard::SplitFiscal), SplitFiscalFlows::pipelines(DigibeeBoard::SvlErp)))->toBe([])
        ->and(SplitFiscalFlows::boardOf('evt-send-estoque-vtex'))->toBe(DigibeeBoard::Vtex)
        ->and(DigibeeBoard::Vtex->shareable())->toBeFalse();
});

it('reads each pipeline\'s own answer: counters, updateCount, the error block, a 404 that is an answer, a webhook ack', function () {
    $this->travelTo('2026-12-11 12:00:00');

    $sync = vtexSampleSync();

    expect($sync->error)->toBeNull()->and($sync->fetched)->toBe(10);
    Http::assertSentCount(8);

    expect(vtexRow('v-hook'))->outcome->toBe(SplitFiscalOutcome::Success)
        ->reference->toBe('Pedido 1682680505916-01 · payment-pending');

    expect(vtexRow('v-order'))->outcome->toBe(SplitFiscalOutcome::Success)
        ->detail->toBe('1 de 1 item processado')
        ->reference->toBe('Pedido 1682670505914-01 · ready-for-handling');
    expect(vtexRow('v-order-bad'))->outcome->toBe(SplitFiscalOutcome::Error)->detail->toBe('1 de 2 itens com erro');

    expect(vtexRow('v-update'))->outcome->toBe(SplitFiscalOutcome::Error)
        ->status_code->toBe(400)
        ->detail->toContain('Erro na atualização do pedido')
        ->detail->toContain('orderId: obrigatorio')
        ->reference->toBe('Pedido 504376-11 · CANCELED');

    expect(vtexRow('v-client'))->outcome->toBe(SplitFiscalOutcome::Success)
        ->reference->toBe('Cadastro 270f502e-d46e-4a95-9b1d-6d90574c3102');

    // "Cliente não localizado" is the lookup's answer, not its failure.
    expect(vtexRow('v-bq'))->outcome->toBe(SplitFiscalOutcome::Success)
        ->status_code->toBe(404)
        ->detail->toBe('Cliente não localizado');

    expect(vtexRow('v-batch'))->outcome->toBe(SplitFiscalOutcome::Success)
        ->detail->toBe('15 de 15 itens processados')
        ->reference->toBe('Lote · loja 1003');

    expect(vtexRow('v-stock'))->outcome->toBe(SplitFiscalOutcome::Success)->reference->toBe('SKU 5059525 · depósito 1006 · 3.000 un.');
    expect(vtexRow('v-price'))->outcome->toBe(SplitFiscalOutcome::Success)->reference->toBe('SKU 5118528 · loja 1001 · R$ 439.900');
    expect(vtexRow('v-price-mute'))->outcome->toBe(SplitFiscalOutcome::Unknown);
});

it('never stores the headers, and keeps the customer\'s document readable', function () {
    vtexSampleSync();

    expect(vtexRow('v-update')->request)->toContain('"headers":"[omitido]"')->not->toContain('52.67.245.111')->not->toContain('2A54482A');
    // VTEX has no magic link, so only credentials are masked (2026-12-16).
    expect(vtexRow('v-bq')->request)->toContain('36386664801');
    expect(vtexRow('v-bq')->response)->toContain('36386664801');
});

it('keeps its own window: one hour on the first read', function () {
    $this->travelTo('2026-12-11 12:00:00');
    vtexSampleSync();

    $run = SplitFiscalSync::lastSucceeded(DigibeeBoard::Vtex);

    expect($run->window_from->diffInHours($run->window_to))->toEqual(1)
        ->and(SplitFiscalSync::lastSucceeded(DigibeeBoard::SvlErp))->toBeNull();
});

it('shows the board to any account, the BigQuery lookup on its own lane', function () {
    $this->travelTo('2026-12-11 12:00:00');
    vtexSampleSync();

    $this->actingAs(vtexMember())->get(route('vtex.index'))
        ->assertOk()
        ->assertSee('E-Commerce / VTEX')
        ->assertSee('Estoque e preço')
        ->assertSee('api-consulta-cliente-vtext-bq')
        ->assertSee('aria-label="BigQuery"', false)
        ->assertSee('VTEX envia para BigQuery, passando pela Digibee')
        ->assertSee('Erro na atualização do pedido')
        ->assertSee('Pedido, SKU, loja ou erro…')
        ->assertDontSee('Compartilhar')
        // In the rail, under "Monitoramento Digibee".
        ->assertSee(route('vtex.index'), false);

    $this->get(route('vtex.index', ['status' => 'error', 'process' => 'pedidos']))
        ->assertOk()->assertSee('1 de 2 itens com erro')->assertDontSee('SKU 5059525');

    $this->getJson(route('vtex.index', ['process' => 'cria-ordem']))->assertUnprocessable();

    $content = $this->getJson(route('vtex.executions.show', vtexRow('v-bq')))->assertOk()->json('content');
    expect($content)->toContain('Cliente não localizado');

    $this->getJson(route('svl-erp.executions.show', vtexRow('v-bq')))->assertNotFound();
});

it('lists the price updates as a table, one field per column, under the feed\'s filters', function () {
    $this->travelTo('2026-12-11 12:00:00');
    vtexSampleSync();

    // On the board, the table's button submits the feed's form to the table.
    $this->actingAs(vtexMember())->get(route('vtex.index'))
        ->assertOk()
        ->assertSee('Atualizações de preço')
        ->assertSee('formaction="' . route('vtex.tables.show', 'precos') . '#ultimas-execucoes"', false);

    $page = $this->actingAs(vtexMember())->get(route('vtex.tables.show', 'precos'))->assertOk();

    $page->assertSeeInOrder(['Data/hora', 'Situação', 'SKU', 'partnerId', 'price', 'totalCost', '_delta.key', '_delta.valor.price', '_delta.valor.totalCost'])
        ->assertSeeInOrder(['5118528', '1001', '439,900', '439,900', '5118528|1001', '439,900', '439,900'])
        ->assertSee('5118529')
        // Only the price pipeline: no stock event, no batch.
        ->assertDontSee('5059525')
        ->assertSee('Exportar CSV')
        ->assertSee('Ver execuções');

    // The status filter narrows it like the feed: the unconfirmed one only.
    $this->actingAs(vtexMember())->get(route('vtex.tables.show', ['table' => 'precos', 'status' => 'unknown']))
        ->assertOk()
        ->assertSee('5118529')
        ->assertDontSee('5118528');

    // So does the search box, on the reference.
    $this->actingAs(vtexMember())->get(route('vtex.tables.show', ['table' => 'precos', 'reference' => 'SKU 5118528']))
        ->assertOk()
        ->assertSee('5118528|1001')
        ->assertDontSee('5118529');
});

it('pages the table by cursor, a hundred rows a page', function () {
    foreach (range(1, 101) as $i) {
        SplitFiscalExecution::create(['execution_key' => "p-{$i}", 'pipeline' => 'evt-send-preco-vtex', 'executed_at' => now()->subSeconds($i), 'outcome' => 'success', 'request' => json_encode(['SKU' => sprintf('SKU-%03d', $i)])]);
    }

    $first = $this->actingAs(vtexMember())->get(route('vtex.tables.show', 'precos'))->assertOk()
        ->assertSee('SKU-001')->assertSee('SKU-100')->assertDontSee('SKU-101')
        ->getContent();

    preg_match('/href="([^"]*cursor=[^"]*)"/', $first, $next);

    $this->actingAs(vtexMember())->get(html_entity_decode($next[1]))->assertOk()
        ->assertSee('SKU-101')->assertDontSee('SKU-100');
});

it('exports every row the filters select as CSV, for Excel in PT-BR', function () {
    $this->travelTo('2026-12-11 12:00:00');
    vtexSampleSync();

    $response = $this->actingAs(vtexMember())->get(route('vtex.tables.export', ['table' => 'precos', 'status' => 'success']))->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('text/csv')
        ->and($response->headers->get('Content-Disposition'))->toContain('precos-2026-12-11-');

    $csv = $response->streamedContent();
    $lines = explode("\n", trim(substr($csv, 3)));

    expect(substr($csv, 0, 3))->toBe("\xEF\xBB\xBF")
        ->and($lines)->toHaveCount(2)
        ->and($lines[0])->toBe('Data/hora;Situação;SKU;partnerId;price;totalCost;_delta.key;_delta.valor.price;_delta.valor.totalCost')
        ->and($lines[1])->toBe('"11/12/2026 08:00:00";Sucesso;5118528;1001;439,900;439,900;5118528|1001;439,900;439,900');
});

it('answers 404 for a table the board does not declare', function () {
    $this->actingAs(vtexMember())->get(route('vtex.tables.show', 'estoque'))->assertNotFound();
    $this->actingAs(vtexMember())->get(route('svl-erp.tables.show', 'precos'))->assertNotFound();
    $this->actingAs(vtexMember())->get(route('split-fiscal.tables.export', 'precos'))->assertNotFound();
});
