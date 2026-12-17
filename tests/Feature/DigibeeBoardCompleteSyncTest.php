<?php

use App\Actions\SplitFiscal\RollUpSplitFiscalExecutions;
use App\Actions\SplitFiscal\SyncSplitFiscalExecutions;
use App\Enums\AccessLevel;
use App\Enums\AccessModule;
use App\Enums\DigibeeBoard;
use App\Enums\UserRole;
use App\Models\DigibeeMonitorSession;
use App\Models\SplitFiscalErrorRollup;
use App\Models\SplitFiscalExecution;
use App\Models\SplitFiscalRollup;
use App\Models\SplitFiscalSync;
use App\Models\User;
use App\Services\SplitFiscal\SplitFiscalBoard;
use Carbon\CarbonImmutable;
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

/** One price update as the Executions route answers it. */
function completeSyncRecord(string $key, string $at): array
{
    return ['timestamp' => $at, 'attributes' => [
        'pipeline.name'             => 'evt-send-preco-vtex',
        'pipeline.key'              => $key,
        'execution.elapsed_time_ms' => 100,
        'payload.request'           => json_encode(['SKU' => $key]),
        'payload.response'          => json_encode(['data' => [], 'updateCount' => 1]),
    ]];
}

/** A stored execution, as the sync would have written it. */
function completeSyncRow(string $key, string $pipeline, string $at, string $outcome = 'success', ?string $detail = null, ?int $elapsed = 100): SplitFiscalExecution
{
    return SplitFiscalExecution::create(['execution_key' => $key, 'pipeline' => $pipeline, 'executed_at' => $at, 'outcome' => $outcome, 'detail' => $detail, 'elapsed_ms' => $elapsed]);
}

function completeSyncMember(): User
{
    $user = User::factory()->create(['role' => UserRole::Member->value]);

    foreach (AccessModule::cases() as $module) {
        $user->setAccessLevel($module, AccessLevel::None);
    }
    $user->save();

    return $user;
}

it('reads oldest first past twenty pages, and a read out of pages carries on where it stopped', function () {
    $this->travelTo('2026-12-17 12:00:00');
    config(['vtex.max_pages' => 25]);
    DigibeeMonitorSession::factory()->create();
    SplitFiscalSync::create(['board' => DigibeeBoard::Vtex, 'trigger' => 'schedule', 'window_from' => '2026-12-17 11:00:00', 'window_to' => '2026-12-17 11:50:00', 'started_at' => '2026-12-17 11:50:00', 'finished_at' => '2026-12-17 11:50:00']);

    $orders = [];
    $pricePages = 0;

    // Thirty pages of price, one execution each, a second apart from 11:48:00;
    // every other pipeline has nothing.
    Http::fake(['core.example.test/monitor/api/v1/executions*' => function (Request $request) use (&$orders, &$pricePages) {
        $body = json_decode($request->body(), true);
        $orders[] = $body['pagination']['order'];

        if (($body['filters']['pipelineName'] ?? null) !== 'evt-send-preco-vtex') {
            return Http::response(['data' => [], 'pagination' => ['hasNext' => false]]);
        }

        $page = (int) ($body['pagination']['cursor'] ?? 0);
        $pricePages++;

        return Http::response([
            'data'       => [completeSyncRecord("p-{$page}", CarbonImmutable::parse('2026-12-17 11:48:00')->addSeconds($page)->format('Y-m-d\TH:i:s.v\Z'))],
            'pagination' => ['hasNext' => $page < 29, 'nextCursor' => (string) ($page + 1)],
        ]);
    }]);

    $run = app(SyncSplitFiscalExecutions::class)->handle(DigibeeBoard::Vtex, SplitFiscalSync::TRIGGER_SCHEDULE);

    // The window started at the last read's end, less the two-minute overlap.
    expect($run->window_from->format('H:i:s'))->toBe('11:48:00')
        ->and(array_unique($orders))->toBe(['ascending'])
        // Twenty-five pages, not the twenty the log search is clamped to.
        ->and($pricePages)->toBe(25)
        ->and(SplitFiscalExecution::where('pipeline', 'evt-send-preco-vtex')->count())->toBe(25)
        ->and($run->truncated)->toBeTrue()
        // Complete up to the last execution read: page 24, at 11:48:24.
        ->and($run->window_to->format('H:i:s'))->toBe('11:48:24')
        // The rollup already counts what was read.
        ->and((int) SplitFiscalRollup::where('pipeline', 'evt-send-preco-vtex')->sum('executions'))->toBe(25);

    // The board says the read is behind, and up to when it is complete.
    $this->actingAs(completeSyncMember())->get(route('vtex.index'))->assertOk()
        ->assertSee('A leitura está atrasada.')
        ->assertSee('o painel já tem tudo até 17/12 08:48', false);

    // The next read starts there, less the overlap — nothing is skipped.
    $this->travelTo('2026-12-17 12:05:00');
    $next = app(SyncSplitFiscalExecutions::class)->handle(DigibeeBoard::Vtex, SplitFiscalSync::TRIGGER_SCHEDULE);

    expect($next->window_from->format('H:i:s'))->toBe('11:46:24');
});

it('is complete when every pipeline ran out of executions before its pages', function () {
    $this->travelTo('2026-12-17 12:00:00');
    DigibeeMonitorSession::factory()->create();

    Http::fake(['core.example.test/monitor/api/v1/executions*' => Http::response(['data' => [], 'pagination' => ['hasNext' => false]])]);

    $run = app(SyncSplitFiscalExecutions::class)->handle(DigibeeBoard::Vtex, SplitFiscalSync::TRIGGER_SCHEDULE);

    expect($run->truncated)->toBeFalse()
        ->and($run->window_to->format('H:i:s'))->toBe('12:00:00');

    $this->actingAs(completeSyncMember())->get(route('vtex.index'))->assertOk()
        ->assertDontSee('A leitura está atrasada.');
});

it('counts each five-minute bucket from the executions, again and never twice', function () {
    $this->travelTo('2026-12-17 12:00:00');
    completeSyncRow('a', 'zfl-cria-ordem-vendas', '2026-12-17 11:01:00', 'success', elapsed: 100);
    completeSyncRow('b', 'zfl-cria-ordem-vendas', '2026-12-17 11:04:59', 'error', 'Material 000000000005048067 com estoque menor ou igual 0', elapsed: 300);
    completeSyncRow('c', 'zfl-cria-ordem-vendas', '2026-12-17 11:05:00', 'error', 'Material 000000000009999999 com estoque menor ou igual 0', elapsed: null);
    SplitFiscalExecution::where('execution_key', 'a')->update(['destination' => 'sap']);

    $rollUp = app(RollUpSplitFiscalExecutions::class);
    $rollUp->rebuild(DigibeeBoard::SvlErp);
    $rollUp->handle(DigibeeBoard::SvlErp, CarbonImmutable::parse('2026-12-17 11:00:00'), CarbonImmutable::parse('2026-12-17 11:10:00'));

    $rows = SplitFiscalRollup::orderBy('bucket_at')->orderBy('outcome')->get()
        ->map(fn (SplitFiscalRollup $row) => [$row->bucket_at->format('H:i'), $row->outcome, $row->destination, $row->executions, $row->elapsed_sum, $row->elapsed_count])
        ->all();

    expect($rows)->toBe([
        ['11:00', 'error', null, 1, 300, 1],
        ['11:00', 'success', 'sap', 1, 100, 1],
        ['11:05', 'error', null, 1, 0, 0],
    ])
        // One family for two materials: the numbers fold.
        ->and(SplitFiscalErrorRollup::orderBy('bucket_at')->get(['bucket_at', 'family', 'executions'])->map(fn ($row) => [$row->bucket_at->format('H:i'), $row->family, $row->executions])->all())
        ->toBe([
            ['11:00', 'Material … com estoque menor ou igual 0', 1],
            ['11:05', 'Material … com estoque menor ou igual 0', 1],
        ]);

    $board = new SplitFiscalBoard(DigibeeBoard::SvlErp);

    expect($board->totals())->toMatchArray(['total' => 3, 'success' => 1, 'error' => 2])
        ->and($board->processes()[0]['stats'][0]['errors'])->toBe([['detail' => 'Material … com estoque menor ou igual 0', 'count' => 2]]);
});

it('keeps the counts of buckets whose executions are no longer kept', function () {
    $this->travelTo('2026-12-17 12:00:00');
    // Stock keeps its single executions 24 hours; its counts stay three days.
    SplitFiscalRollup::create(['pipeline' => 'evt-send-estoque-vtex', 'bucket_at' => '2026-12-15 12:00:00', 'outcome' => 'success', 'executions' => 1200, 'elapsed_sum' => 0, 'elapsed_count' => 0]);
    completeSyncRow('recent', 'evt-send-estoque-vtex', '2026-12-17 11:30:00');

    app(RollUpSplitFiscalExecutions::class)->rebuild(DigibeeBoard::Vtex);

    expect(SplitFiscalRollup::where('pipeline', 'evt-send-estoque-vtex')->orderBy('bucket_at')->pluck('executions')->all())->toBe([1200, 1])
        ->and((new SplitFiscalBoard(DigibeeBoard::Vtex, '3d'))->totals()['total'])->toBe(1201)
        ->and((new SplitFiscalBoard(DigibeeBoard::Vtex))->totals()['total'])->toBe(1);
});

it('counts every day still stored on the first count, stock and price included', function () {
    $this->travelTo('2026-12-17 12:00:00');
    // Stored before stock and price kept 24 hours: the migration's count must
    // take them, or the board loses two days of history on deploy.
    completeSyncRow('2d', 'evt-send-estoque-vtex', '2026-12-15 12:30:00');
    completeSyncRow('1h', 'evt-send-estoque-vtex', '2026-12-17 11:00:00');

    $this->artisan('digibee-board:rollup')->assertSuccessful();

    expect((new SplitFiscalBoard(DigibeeBoard::Vtex, '3d'))->totals()['total'])->toBe(2);
});

it('counts the cards from the rollup, not from the executions', function () {
    $this->travelTo('2026-12-17 12:00:00');
    // An execution not yet counted is listed but not counted …
    completeSyncRow('uncounted', 'evt-send-preco-vtex', '2026-12-17 11:59:00');
    // … and a count whose executions are gone still counts.
    SplitFiscalRollup::create(['pipeline' => 'evt-send-preco-vtex', 'bucket_at' => '2026-12-17 10:00:00', 'outcome' => 'error', 'executions' => 7, 'elapsed_sum' => 700, 'elapsed_count' => 7]);

    $board = new SplitFiscalBoard(DigibeeBoard::Vtex);

    expect($board->totals())->toMatchArray(['total' => 7, 'error' => 7, 'success' => 0])
        ->and(array_sum(array_column($board->activity()['buckets'], 'error')))->toBe(7)
        ->and($board->executions()->pluck('execution_key')->all())->toBe(['uncounted']);
});

it('says under the feed and the price table when single executions are kept less than the period', function () {
    $this->travelTo('2026-12-17 12:00:00');
    $note = 'Estoque e preço: as execuções uma a uma ficam guardadas por 24 horas';
    $user = completeSyncMember();

    $this->actingAs($user)->get(route('vtex.index'))->assertOk()->assertDontSee($note);
    $this->actingAs($user)->get(route('vtex.index', ['period' => '3d']))->assertOk()->assertSee($note);
    // A process without stock or price keeps everything three days.
    $this->actingAs($user)->get(route('vtex.index', ['period' => '3d', 'process' => 'pedidos']))->assertOk()->assertDontSee($note);
    $this->actingAs($user)->get(route('vtex.tables.show', ['table' => 'precos', 'period' => '3d']))->assertOk()->assertSee($note);
    $this->actingAs($user)->get(route('split-fiscal.index', ['period' => '7d']))->assertOk()->assertDontSee($note);
});

it('counts the price table from the rollup, from where its executions are kept', function () {
    $this->travelTo('2026-12-17 12:00:00');
    SplitFiscalRollup::create(['pipeline' => 'evt-send-preco-vtex', 'bucket_at' => '2026-12-17 10:00:00', 'outcome' => 'success', 'executions' => 1500, 'elapsed_sum' => 0, 'elapsed_count' => 0]);
    SplitFiscalRollup::create(['pipeline' => 'evt-send-preco-vtex', 'bucket_at' => '2026-12-17 10:00:00', 'outcome' => 'error', 'executions' => 20, 'elapsed_sum' => 0, 'elapsed_count' => 0]);
    // Two days ago: counted on the board, but no longer listed.
    SplitFiscalRollup::create(['pipeline' => 'evt-send-preco-vtex', 'bucket_at' => '2026-12-15 13:00:00', 'outcome' => 'success', 'executions' => 900, 'elapsed_sum' => 0, 'elapsed_count' => 0]);

    expect((new SplitFiscalBoard(DigibeeBoard::Vtex, '3d'))->countFromRollup('evt-send-preco-vtex'))->toBe(1520)
        ->and((new SplitFiscalBoard(DigibeeBoard::Vtex, '3d', status: 'error'))->countFromRollup('evt-send-preco-vtex'))->toBe(20)
        ->and((new SplitFiscalBoard(DigibeeBoard::Vtex, '3d', process: 'pedidos'))->countFromRollup('evt-send-preco-vtex'))->toBe(0)
        // A search reads the executions: the rollup has no text.
        ->and((new SplitFiscalBoard(DigibeeBoard::Vtex, reference: 'SKU'))->countFromRollup('evt-send-preco-vtex'))->toBeNull();

    $this->actingAs(completeSyncMember())->get(route('vtex.tables.show', ['table' => 'precos', 'period' => '3d']))->assertOk()->assertSee('1.520');
});

it('prunes stock and price after a day, the rest of the board and the counts after three', function () {
    $this->travelTo('2026-12-17 12:00:00');
    completeSyncRow('stock-old', 'evt-send-estoque-vtex', '2026-12-16 11:00:00');
    completeSyncRow('stock-new', 'evt-send-estoque-vtex', '2026-12-16 13:00:00');
    completeSyncRow('order-2d', 'evt-pedido-vtex-sap', '2026-12-15 12:30:00');
    completeSyncRow('order-4d', 'evt-pedido-vtex-sap', '2026-12-13 12:00:00');
    SplitFiscalRollup::create(['pipeline' => 'evt-send-estoque-vtex', 'bucket_at' => '2026-12-15 12:30:00', 'outcome' => 'success', 'executions' => 1, 'elapsed_sum' => 0, 'elapsed_count' => 0]);
    SplitFiscalRollup::create(['pipeline' => 'evt-send-estoque-vtex', 'bucket_at' => '2026-12-13 12:00:00', 'outcome' => 'success', 'executions' => 1, 'elapsed_sum' => 0, 'elapsed_count' => 0]);
    SplitFiscalErrorRollup::create(['pipeline' => 'evt-send-estoque-vtex', 'bucket_at' => '2026-12-13 12:00:00', 'family' => 'x', 'executions' => 1]);

    $this->artisan('model:prune', ['--model' => [SplitFiscalExecution::class, SplitFiscalRollup::class, SplitFiscalErrorRollup::class]])->assertSuccessful();

    expect(SplitFiscalExecution::orderBy('execution_key')->pluck('execution_key')->all())->toBe(['order-2d', 'stock-new'])
        ->and(SplitFiscalRollup::pluck('bucket_at')->map->format('d/m')->all())->toBe(['15/12'])
        ->and(SplitFiscalErrorRollup::count())->toBe(0);
});

it('recounts the board from the command', function () {
    completeSyncRow('a', 'promoberp-nota-entrada', now()->subMinutes(3)->toDateTimeString());

    $this->artisan('digibee-board:rollup', ['board' => 'split-fiscal'])->assertSuccessful();
    $this->artisan('digibee-board:rollup', ['board' => 'nope'])->assertFailed();

    expect((int) SplitFiscalRollup::sum('executions'))->toBe(1);
});
