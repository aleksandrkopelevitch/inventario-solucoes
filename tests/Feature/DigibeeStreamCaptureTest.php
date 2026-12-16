<?php

use App\Actions\Digibee\CaptureDigibeeStreamBatch;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * The Data Streaming capture is a public endpoint that receives production
 * payloads, so what is asserted first is who it refuses and what it must NOT
 * write.
 */
beforeEach(function () {
    Storage::fake('local');
    Cache::forget(CaptureDigibeeStreamBatch::BYTES_KEY);
    Cache::forget(CaptureDigibeeStreamBatch::DROPPED_KEY);

    config()->set('services.digibee.stream_capture', [
        'token'     => 'capture-secret',
        'dir'       => 'digibee-stream-capture',
        'max_bytes' => 10 * 1024 * 1024,
    ]);
});

function streamPost(string $body, array $headers = [], string $path = '/services/collector')
{
    $server = ['CONTENT_TYPE' => 'application/json'];

    foreach ($headers + ['Authorization' => 'Splunk capture-secret'] as $name => $value) {
        $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
    }

    return test()->call('POST', $path, [], [], [], $server, $body);
}

/** @return array<string, mixed> */
function capturedBatches(): array
{
    return collect(Storage::disk('local')->allFiles('digibee-stream-capture'))
        ->map(fn (string $path) => json_decode(Storage::disk('local')->get($path), true))
        ->all();
}

it('does not exist while no token is configured', function () {
    config()->set('services.digibee.stream_capture.token', '');

    streamPost('{"event":"x"}')->assertNotFound();
    $this->get('/services/collector/health')->assertNotFound();

    expect(capturedBatches())->toBe([]);
});

it('refuses a wrong or missing token the way HEC does, and writes nothing', function () {
    streamPost('{"event":"x"}', ['Authorization' => 'Splunk wrong'])
        ->assertStatus(401)
        ->assertExactJson(['text' => 'Invalid token', 'code' => 4]);

    $this->call('POST', '/services/collector', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"event":"x"}')
        ->assertStatus(401);

    expect(capturedBatches())->toBe([]);
});

it('captures a gzipped batch of concatenated events, redacted', function () {
    $events = json_encode([
        'time'  => 1764790000.123,
        'host'  => 'digibee',
        'event' => [
            'pipelineName' => 'evt-pedido-vtex-sap',
            'logMessage'   => 'Entrada - {"headers":{"Authorization":"Basic bGVvOnNlY3JldA=="},"customer":{"document":"20335613802"}}',
        ],
    ]) . "\n" . json_encode(['event' => ['pipelineName' => 'evt-send-estoque-vtex', 'email' => 'someone@example.com']]);

    streamPost(gzencode($events), ['Content-Encoding' => 'gzip', 'User-Agent' => 'OpenTelemetry Collector'])
        ->assertOk()
        ->assertExactJson(['text' => 'Success', 'code' => 0]);

    $batches = capturedBatches();
    $file = json_encode($batches);

    expect($batches)->toHaveCount(1)
        ->and($batches[0]['format'])->toBe('json-values')
        ->and($batches[0]['value_count'])->toBe(2)
        ->and($batches[0]['auth_scheme'])->toBe('Splunk')
        ->and($batches[0]['headers']['content-encoding'])->toBe('gzip')
        ->and($batches[0]['headers']['user-agent'])->toBe('OpenTelemetry Collector')
        ->and($batches[0]['bytes']['decoded'])->toBe(strlen($events))
        ->and($batches[0]['values'][0]['event']['pipelineName'])->toBe('evt-pedido-vtex-sap')
        ->and($file)
        ->not->toContain('bGVvOnNlY3JldA==')
        ->not->toContain('capture-secret')
        // Credentials only: personal data is not masked since 2026-12-16.
        ->toContain('20335613802')
        ->toContain('someone@example.com');
});

it('keeps a body that is not concatenated JSON as redacted text instead of refusing it', function () {
    streamPost('plain line from pipeline cpf 203.356.138-02', ['Authorization' => 'Bearer capture-secret'])
        ->assertOk();

    $batch = capturedBatches()[0];

    expect($batch['format'])->toBe('text')
        ->and($batch['auth_scheme'])->toBe('Bearer')
        ->and($batch['text'])->toContain('plain line from pipeline')
        ->and($batch['text'])->toContain('203.356.138-02');
});

it('keeps only the size and first bytes of a body that will not inflate', function () {
    streamPost("\x1f\x8bnot really gzip 20335613802", ['Content-Encoding' => 'gzip'])->assertOk();

    $batch = capturedBatches()[0];

    expect($batch['format'])->toBe('undecodable')
        ->and($batch)->not->toHaveKey('text')
        ->and($batch['first_bytes_hex'])->toHaveLength(32);
});

it('acknowledges but drops batches once the capture is full', function () {
    config()->set('services.digibee.stream_capture.max_bytes', 1500);

    streamPost(json_encode(['event' => str_repeat('a', 600)]))->assertOk();
    streamPost(json_encode(['event' => str_repeat('b', 600)]))->assertOk();
    streamPost(json_encode(['event' => str_repeat('c', 600)]))->assertOk();

    expect(capturedBatches())->toHaveCount(1)
        ->and((int) Cache::get(CaptureDigibeeStreamBatch::DROPPED_KEY))->toBe(2);
});

it('answers the HEC health check without a token', function () {
    $this->get('/services/collector/health')
        ->assertOk()
        ->assertExactJson(['text' => 'HEC is healthy', 'code' => 17]);
});

it('accepts the event and raw tails a HEC sender may append', function () {
    streamPost('{"event":"x"}', [], '/services/collector/event')->assertOk();
    streamPost('{"event":"y"}', [], '/services/collector/raw')->assertOk();

    expect(collect(capturedBatches())->pluck('path')->sort()->values()->all())
        ->toBe(['/services/collector/event', '/services/collector/raw']);
});
