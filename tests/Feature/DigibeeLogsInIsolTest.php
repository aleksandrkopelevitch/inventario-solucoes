<?php

use App\Enums\AccessLevel;
use App\Enums\AccessModule;
use App\Enums\DigibeeLogReportStatus;
use App\Enums\UserRole;
use App\Mail\DigibeeSessionExpiredMail;
use App\Mcp\Actor;
use App\Mcp\ToolRegistry;
use App\Models\DigibeeLogLookup;
use App\Models\DigibeeLogReport;
use App\Models\DigibeeMonitorSession;
use App\Models\McpToken;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    config(['services.digibee.monitor.endpoint' => 'https://core.example.test']);
    Http::preventStrayRequests();
    Storage::fake('local');
});

/** An account that reads the Integrations module (Leitor). */
function digibeeLogsReader(): User
{
    return User::factory()->reader(AccessModule::Integrations)->create();
}

function digibeeLogsNoAccess(): User
{
    $user = User::factory()->create(['role' => UserRole::Member->value]);
    $user->setAccessLevel(AccessModule::Integrations, AccessLevel::None);
    $user->save();

    return $user;
}

/** Two executions of one pipeline: the payload search finds both, the line search one. */
function digibeeLogsFakePlatform(): void
{
    $execution = fn (string $key) => ['timestamp' => '2026-11-06T13:00:00Z', 'attributes' => [
        'pipeline.name'             => 'evt-pedido-vtex-sap', 'pipeline.version' => '2.0', 'pipeline.key' => $key,
        'execution.elapsed_time_ms' => 1500, 'payload.request' => '{"orderId":"1234567890-01","cpf":"123.456.789-09"}',
        'payload.response'          => '{"code":500}',
    ]];
    $csv = "timestamp;logLevel;logMessage\n"
        . "2026-11-06T13:00:02Z;ERROR;SAP timeout on order 1234567890-01 for CPF 123.456.789-09\n"
        . "2026-11-06T13:00:01Z;INFO;Order 1234567890-01 received\n";

    Http::fake([
        'core.example.test/monitor/api/v1/pipeline-logs*' => Http::response(['data' => [['timestamp' => '2026-11-06T13:00:02Z', 'attributes' => ['pipeline.name' => 'evt-pedido-vtex-sap', 'pipeline.version' => '2.0', 'pipeline.key' => 'k-1'], 'body' => 'SAP timeout on order 1234567890-01']], 'pagination' => ['hasNext' => false], 'total' => 1]),
        'core.example.test/monitor/api/v1/executions*'    => Http::response(['data' => [$execution('k-1'), $execution('k-2')], 'pagination' => ['hasNext' => false], 'total' => 2]),
        'core.example.test/runtime/*'                     => Http::response($csv),
    ]);
}

it('prunes reports and their files past the retention', function () {
    $old = DigibeeLogReport::factory()->done()->create(['created_at' => now()->subDays(11)]);
    Storage::disk('local')->put($old->file(), '{}');
    $recent = DigibeeLogReport::factory()->done()->create();

    $this->artisan('model:prune', ['--model' => [DigibeeLogReport::class]])->assertSuccessful();

    $this->assertModelMissing($old);
    $this->assertModelExists($recent);
    expect(Storage::disk('local')->exists($old->file()))->toBeFalse();
});

// ── the /mcp tools ──────────────────────────────────────────────────────

function digibeeIsolMcp(string $tool, array $arguments, string $token): array
{
    $result = test()->postJson(route('mcp.handle'), [
        'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments],
    ], ['Authorization' => 'Bearer ' . $token])->assertOk()->json('result');

    return ['isError' => $result['isError'], 'text' => $result['content'][0]['text']];
}

it('reads the recipient list from a comma-separated variable', function () {
    putenv('DIGIBEE_SESSION_ALERT_TO= a@example.org , ,b@example.org');
    $services = require config_path('services.php');
    putenv('DIGIBEE_SESSION_ALERT_TO');

    expect($services['digibee']['monitor']['session_alert_to'])->toBe(['a@example.org', 'b@example.org']);
});

// The session lapsing is the admins' problem: the MCP tools say so and
// e-mail them, once per lapse.
it('tells the caller the session expired and e-mails the admins once', function () {
    Mail::fake();
    DigibeeMonitorSession::factory()->expired()->create();
    $admin = User::factory()->create(['role' => UserRole::Admin->value]);
    $plain = McpToken::mint('Claude do time')['plain'];

    expect(digibeeIsolMcp('count_digibee_executions', ['pipeline' => 'evt-pedido-vtex-sap'], $plain)['isError'])->toBeTrue();
    expect(digibeeIsolMcp('count_digibee_executions', ['pipeline' => 'evt-pedido-vtex-sap'], $plain)['isError'])->toBeTrue();

    Mail::assertQueued(DigibeeSessionExpiredMail::class, 1);
    Mail::assertQueued(DigibeeSessionExpiredMail::class, fn ($mail) => $mail->hasTo($admin->email));
    Http::assertNothingSent();
});

it('e-mails only the configured recipients when there are any, not the admins', function () {
    Mail::fake();
    config(['services.digibee.monitor.session_alert_to' => ['renova@example.org']]);
    DigibeeMonitorSession::factory()->expired()->create();
    $admin = User::factory()->create(['role' => UserRole::Admin->value]);

    digibeeIsolMcp('count_digibee_executions', ['pipeline' => 'evt-pedido-vtex-sap'], McpToken::mint('Claude do time')['plain']);

    Mail::assertQueued(DigibeeSessionExpiredMail::class, 1);
    Mail::assertQueued(DigibeeSessionExpiredMail::class, fn ($mail) => $mail->hasTo('renova@example.org') && ! $mail->hasTo($admin->email));
});

it('offers the four tools to whoever reads Integrations, as reading the outside world', function () {
    $registry = app(ToolRegistry::class);
    $names = fn (User $user) => array_map(fn ($tool) => $tool->name(), $registry->all(Actor::fromUser($user)));

    expect($names(digibeeLogsReader()))->toContain('search_digibee_logs', 'count_digibee_executions', 'query_digibee_report', 'get_digibee_execution')
        ->and($names(digibeeLogsNoAccess()))->not->toContain('search_digibee_logs');

    $described = collect($registry->describe(Actor::fromUser(digibeeLogsReader())))->keyBy('name');
    expect($described['search_digibee_logs']['annotations']['openWorldHint'])->toBeTrue()
        ->and($described['search_solutions']['annotations']['openWorldHint'] ?? false)->toBeFalse()
        ->and($described['search_digibee_logs']['description'])->toContain('no iSol');
});

it('searches through /mcp into a report, and queries it by its id', function () {
    DigibeeMonitorSession::factory()->create();
    digibeeLogsFakePlatform();
    ['token' => $token, 'plain' => $plain] = McpToken::mint('Claude do time');

    $answer = digibeeIsolMcp('search_digibee_logs', ['term' => '1234567890-01', 'since' => '1d'], $plain);
    $data = json_decode($answer['text'], true);

    expect($answer['isError'])->toBeFalse()
        // Personal data reaches the client as it is (2026-12-16).
        ->and($answer['text'])->toContain('123.456.789-09')
        ->and($data['coverage']['executions_found'])->toBe(2);

    $report = DigibeeLogReport::query()->where('uuid', $data['report'])->sole();
    expect($report->source)->toBe('mcp')
        ->and($report->mcp_token_id)->toBe($token->id)
        ->and($report->status)->toBe(DigibeeLogReportStatus::Done)
        ->and(DigibeeLogLookup::query()->where('action', 'report')->value('mcp_token_id'))->toBe($token->id);

    Http::fake();
    $query = json_decode(digibeeIsolMcp('query_digibee_report', ['report' => $data['report'], 'level' => 'ERROR'], $plain)['text'], true);
    expect($query['matching'])->toBe(2);
    Http::assertNothingSent();
});

it('tells the model an admin renews the session, never to open a terminal', function () {
    Mail::fake();
    $plain = McpToken::mint('Claude do time')['plain'];

    $answer = digibeeIsolMcp('count_digibee_executions', ['pipeline' => 'evt-pedido-vtex-sap'], $plain);

    expect($answer['isError'])->toBeTrue()
        ->and($answer['text'])->toContain(route('digibee-session.index'))
        ->not->toContain('digibee:monitor:login');
});
