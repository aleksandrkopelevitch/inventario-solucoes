<?php

use App\Actions\SplitFiscal\RollUpSplitFiscalExecutions;
use App\Enums\AccessLevel;
use App\Enums\AccessModule;
use App\Enums\DigibeeBoard;
use App\Enums\UserRole;
use App\Mcp\Actor;
use App\Mcp\ToolRegistry;
use App\Models\McpToken;
use App\Models\SplitFiscalExecution;
use App\Models\SplitFiscalSync;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(LazilyRefreshDatabase::class);

/** One `tools/call`, decoded. */
function boardTool(string $name, array $arguments): array
{
    $result = test()->postJson(
        route('mcp.handle'),
        ['jsonrpc'       => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]],
        ['Authorization' => 'Bearer ' . McpToken::mint('Test')['plain']],
    )->assertOk()->json('result');

    return ['isError' => $result['isError'], 'text' => $result['content'][0]['text'], 'data' => json_decode($result['content'][0]['text'], true)];
}

function boardMcpRows(): void
{
    SplitFiscalSync::create(['board' => DigibeeBoard::SvlErp, 'trigger' => 'schedule', 'window_from' => now()->subHour(), 'window_to' => now()->subMinute(), 'fetched' => 3, 'started_at' => now()->subMinute(), 'finished_at' => now()->subMinute()]);

    SplitFiscalExecution::create(['execution_key' => 'svl-sap-nok', 'pipeline' => 'zfl-cria-ordem-vendas', 'executed_at' => now()->subMinutes(10), 'status_code' => 200, 'outcome' => 'error', 'destination' => 'sap',
        'reference'                               => 'Pedido 40103866 · loja 1075', 'detail' => 'Material 000000000005048067 com estoque menor ou igual 0',
        'request'                                 => '{"body":"<I_ZFLTB010>[omitido]</I_ZFLTB010><PARTNER_ID>1075</PARTNER_ID>"}', 'response' => '{"body":"<E_RESULTADO>NOK</E_RESULTADO>"}']);
    SplitFiscalExecution::create(['execution_key' => 'svl-via-ok', 'pipeline' => 'zcav-cria-ordem-vendas', 'executed_at' => now()->subMinutes(5), 'status_code' => 200, 'outcome' => 'success', 'destination' => 'viasoft',
        'reference'                               => 'Pedido 40104122 · ordem 51234 · loja 2425', 'request' => '{}', 'response' => '{}']);
    SplitFiscalExecution::create(['execution_key' => 'svl-status-ok', 'pipeline' => 'zfl-muda-status-ordem', 'executed_at' => now()->subMinutes(2), 'status_code' => 200, 'outcome' => 'success', 'destination' => 'sap',
        'reference'                               => 'Ordem 1926223477 · status 50 · loja 1048', 'request' => '{}', 'response' => '{}']);
    // Another board's execution: never listed or opened from svl-erp.
    SplitFiscalExecution::create(['execution_key' => 'sf-1', 'pipeline' => 'promoberp-nota-entrada', 'executed_at' => now()->subMinutes(3), 'outcome' => 'success', 'reference' => 'NF 5600', 'request' => '{}', 'response' => '{}']);

    // The totals count from the rollup, which the sync keeps.
    app(RollUpSplitFiscalExecutions::class)->rebuild(DigibeeBoard::SvlErp);
    app(RollUpSplitFiscalExecutions::class)->rebuild(DigibeeBoard::SplitFiscal);
}

it('reads a board as its screen shows it, from the local copy and never from Digibee', function () {
    Http::fake();
    boardMcpRows();

    $board = boardTool('get_digibee_board', ['board' => 'svl-erp']);

    expect($board['isError'])->toBeFalse()
        ->and($board['data'])
        ->title->toBe('SVL ⇄ ERP')
        ->url->toBe(route('svl-erp.index'))
        ->totals->toMatchArray(['total' => 3, 'success' => 2, 'error' => 1, 'unknown' => 0, 'rate' => 66])
        ->and($board['data']['freshness']['last_successful_read'])->not->toBeNull()
        ->and($board['data']['systems']['erp']['received_by_destination'])->toBe(['sap' => 2, 'viasoft' => 1])
        ->and(array_column($board['data']['processes'], 'key'))->toBe(['cria-ordem', 'status-ordem', 'cancela-ordem'])
        ->and($board['data']['processes'][0]['steps'][0])->toMatchArray([
            'pipeline'   => 'zfl-cria-ordem-vendas',
            'error'      => 1,
            'top_errors' => [['detail' => 'Material … com estoque menor ou igual 0', 'count' => 1]],
        ])
        // Newest first, the other board's execution left out, no numeric id.
        ->and(array_column($board['data']['executions']['items'], 'execution_key'))->toBe(['svl-status-ok', 'svl-via-ok', 'svl-sap-nok'])
        ->and($board['data']['executions']['items'][2])->toMatchArray(['outcome' => 'error', 'destination' => 'sap', 'detail' => 'Material 000000000005048067 com estoque menor ou igual 0'])
        ->and($board['data']['executions']['items'][2])->not->toHaveKey('id');

    Http::assertNothingSent();
});

it('filters like the screen and pages with offset', function () {
    boardMcpRows();

    $errors = boardTool('get_digibee_board', ['board' => 'svl-erp', 'status' => 'error']);
    expect(array_column($errors['data']['executions']['items'], 'execution_key'))->toBe(['svl-sap-nok'])
        ->and($errors['data']['url'])->toBe(route('svl-erp.index', ['status' => 'error']));

    $viasoft = boardTool('get_digibee_board', ['board' => 'svl-erp', 'destination' => 'viasoft']);
    expect(array_column($viasoft['data']['executions']['items'], 'execution_key'))->toBe(['svl-via-ok']);

    $search = boardTool('get_digibee_board', ['board' => 'svl-erp', 'search' => 'ESTOQUE']);
    expect(array_column($search['data']['executions']['items'], 'execution_key'))->toBe(['svl-sap-nok']);

    $page = boardTool('get_digibee_board', ['board' => 'svl-erp', 'limit' => 1, 'offset' => 1]);
    expect(array_column($page['data']['executions']['items'], 'execution_key'))->toBe(['svl-via-ok'])
        ->and($page['data']['executions']['has_more'])->toBeTrue();

    expect(boardTool('get_digibee_board', ['board' => 'svl-erp', 'limit' => 0])['data']['executions']['items'])->toBe([])
        ->and(boardTool('get_digibee_board', ['board' => 'split-fiscal'])['data']['executions']['items'][0]['execution_key'])->toBe('sf-1');
});

it('refuses a filter it does not know rather than answering unfiltered', function () {
    boardMcpRows();

    expect(boardTool('get_digibee_board', ['board' => 'nope']))->isError->toBeTrue()
        ->and(boardTool('get_digibee_board', ['board' => 'svl-erp', 'period' => '30d'])['isError'])->toBeTrue()
        ->and(boardTool('get_digibee_board', ['board' => 'svl-erp', 'process' => 'nota-entrada'])['isError'])->toBeTrue()
        ->and(boardTool('get_digibee_board', ['board' => 'svl-erp', 'destination' => 'promob'])['isError'])->toBeTrue()
        ->and(boardTool('get_digibee_board', ['board' => 'split-fiscal', 'destination' => 'sap'])['text'])->toContain('não separa por destino');
});

it('opens one execution with its stored payloads, and only on its own board', function () {
    boardMcpRows();

    $execution = boardTool('get_digibee_board_execution', ['board' => 'svl-erp', 'execution_key' => 'svl-sap-nok']);

    expect($execution['isError'])->toBeFalse()
        ->and($execution['data'])->toMatchArray(['outcome' => 'error', 'from' => 'SVL', 'to' => 'SAP', 'step' => 'Finalizar pedido'])
        ->and($execution['data']['request']['content'])->toContain('[omitido]')
        ->and($execution['data']['response']['content'])->toContain('NOK');

    expect(boardTool('get_digibee_board_execution', ['board' => 'svl-erp', 'execution_key' => 'sf-1']))->isError->toBeTrue()
        ->and(boardTool('get_digibee_board_execution', ['board' => 'svl-erp', 'execution_key' => 'missing'])['isError'])->toBeTrue()
        ->and(boardTool('get_digibee_board_execution', ['board' => 'split-fiscal', 'execution_key' => 'sf-1'])['isError'])->toBeFalse();
});

it('is offered to every account, like the boards, without the Integrations module', function () {
    $user = User::factory()->create(['role' => UserRole::Member->value]);
    $user->setAccessLevel(AccessModule::Integrations, AccessLevel::None);

    $names = array_map(fn ($tool) => $tool->name(), app(ToolRegistry::class)->all(Actor::fromUser($user)));

    expect($names)->toContain('get_digibee_board', 'get_digibee_board_execution')
        ->not->toContain('search_digibee_logs');
});
