<?php

use App\Enums\UserRole;
use App\Models\DocumentationPage;
use App\Models\Notebook;
use App\Models\User;
use App\Support\Media\GuardedMediaDownloader;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

/*
| The documentation editor's "paste image URL": what only the DOWNLOAD can
| reveal. Each of these was a 500 and an ERROR line in production on
| 2026-11-29; a refused redirect into the network was not refused at all.
| Hosts are IP literals so `PublicUrl` never touches DNS.
*/

beforeEach(function () {
    Storage::fake('public');
    Http::preventStrayRequests();

    $this->notebook = Notebook::factory()->create();
    $this->page = DocumentationPage::factory()->for($this->notebook)->create();
    $this->admin = User::factory()->create(['role' => UserRole::Admin->value]);
});

function pastedImageBytes(): string
{
    $file = UploadedFile::fake()->image('logo.png', 32, 32);

    return file_get_contents($file->getPathname());
}

function pasteImageUrl(string $url)
{
    return test()->actingAs(test()->admin)
        ->postJson(route('notebooks.pages.media', [test()->notebook, test()->page]), ['url' => $url]);
}

it('downloads through the guarded downloader', function () {
    expect(config('media-library.media_downloader'))->toBe(GuardedMediaDownloader::class);
});

it('stores a pasted image, following a redirect to another public address', function () {
    Http::fake([
        'https://8.8.8.8/old.png' => Http::response('', 302, ['Location' => 'https://1.1.1.1/new.png']),
        'https://1.1.1.1/new.png' => Http::response(pastedImageBytes(), 200, ['Content-Type' => 'image/png']),
    ]);

    pasteImageUrl('https://8.8.8.8/old.png')
        ->assertOk()
        ->assertJson(['success' => 1]);

    expect($this->page->fresh()->getMedia('docs'))->toHaveCount(1);
});

it('refuses a redirect into the internal network without requesting it', function (string $target) {
    Http::fake(['https://8.8.8.8/*' => Http::response('', 302, ['Location' => $target])]);

    $response = pasteImageUrl('https://8.8.8.8/logo.png')
        ->assertStatus(422)
        ->assertJson(['type' => 'warning']);

    expect($response->json('message'))->toContain('Não foi possível baixar a imagem')
        ->and($this->page->fresh()->getMedia('docs'))->toHaveCount(0);

    // Only the public first hop was ever requested.
    Http::assertSentCount(1);
})->with([
    'loopback'       => 'http://127.0.0.1:6379/',
    'cloud metadata' => 'http://169.254.169.254/latest/meta-data/',
    'private range'  => 'http://10.255.255.1/',
    'not http'       => 'file:///etc/passwd',
]);

it('answers 422, not 500, when the address does not serve an image', function (int $status, string $body, string $type, string $expected) {
    Http::fake(['https://8.8.8.8/*' => Http::response($body, $status, ['Content-Type' => $type])]);

    $response = pasteImageUrl('https://8.8.8.8/thing.png')->assertStatus(422);

    expect($response->json('message'))->toContain($expected)
        ->and($this->page->fresh()->getMedia('docs'))->toHaveCount(0);
})->with([
    '404'        => [404, 'nope', 'text/plain', 'HTTP 404'],
    'empty body' => [200, '', 'image/png', 'vazio'],
    'html'       => [200, '<html><body>hi</body></html>', 'text/html', 'não devolveu uma imagem'],
]);

it('answers 422, not 500, for a file name the library refuses', function () {
    Http::fake(['https://8.8.8.8/*' => Http::response(pastedImageBytes(), 200, ['Content-Type' => 'image/png'])]);

    pasteImageUrl('https://8.8.8.8/index.php')->assertStatus(422);

    expect($this->page->fresh()->getMedia('docs'))->toHaveCount(0);
});
