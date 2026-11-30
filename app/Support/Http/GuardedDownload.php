<?php

namespace App\Support\Http;

use App\Rules\PublicUrl;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Psr\Http\Message\StreamInterface;

/**
 * Downloads a URL somebody handed the server, without letting it reach the
 * server's own network.
 *
 * `PublicUrl` judges ONE address. Checking it on the URL a person typed and
 * then letting the HTTP client follow redirects on its own is the textbook way
 * around it: a public redirector answering 302 to `127.0.0.1` or
 * `169.254.169.254` passes the check and the fetch lands inside. So redirects
 * are followed BY HAND here, and every hop is checked again before it is
 * requested.
 *
 * Two callers: the MCP's picture arguments (`App\Mcp\Support\ImageArgument`)
 * and the documentation editor's "paste image URL", through
 * `App\Support\Media\GuardedMediaDownloader`. The editor's path used Spatie's
 * default downloader until 2026-11-30 — an `fopen()` that follows redirects
 * itself — so the check in `UploadDocumentationMediaRequest` covered the first
 * address only.
 *
 * DNS is still resolved twice (once by `PublicUrl`, once by the client), so a
 * DNS-rebinding race stays open; that is the residual `PublicUrl` documents.
 */
final class GuardedDownload
{
    public const MAX_REDIRECTS = 3;

    /**
     * The path of a temporary file holding the body (the caller deletes it), or
     * why there is none — a PT-BR fragment, lowercase, for the caller to prefix.
     *
     * The body is read no further than `$maxBytes` plus one chunk: a
     * Content-Length can lie, or be missing.
     *
     * @return string|array{error: string}
     */
    public static function toTemporaryFile(string $url, int $maxBytes, string $accept = '*/*', int $timeout = 20): string|array
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $check = Validator::make(['url' => $url], ['url' => ['url:http,https', 'max:2048', new PublicUrl]]);

            if ($check->fails()) {
                return ['error' => $check->errors()->first('url')];
            }

            try {
                $response = Http::timeout($timeout)
                    ->connectTimeout(5)
                    ->withoutRedirecting()
                    ->withOptions(['stream' => true])
                    ->accept($accept)
                    ->get($url);
            } catch (ConnectionException) {
                return ['error' => 'não foi possível conectar ao endereço da imagem.'];
            }

            if ($response->redirect() && filled($location = $response->header('Location'))) {
                $url = (string) UriResolver::resolve(new Uri($url), new Uri($location));

                continue;
            }

            if (! $response->successful()) {
                return ['error' => "o endereço da imagem respondeu HTTP {$response->status()}."];
            }

            return self::save($response->toPsrResponse()->getBody(), $maxBytes);
        }

        return ['error' => 'o endereço da imagem redireciona vezes demais.'];
    }

    /** @return string|array{error: string} */
    private static function save(StreamInterface $body, int $maxBytes): string|array
    {
        $path = tempnam(sys_get_temp_dir(), 'guarded-download-');
        $file = fopen($path, 'wb');
        $written = 0;

        while (! $body->eof() && $written <= $maxBytes) {
            $written += (int) fwrite($file, $body->read(65536));
        }

        fclose($file);
        $body->close();

        if ($written > $maxBytes) {
            @unlink($path);

            return ['error' => 'a imagem passa de ' . round($maxBytes / 1024 / 1024, 1) . ' MB.'];
        }

        if ($written === 0) {
            @unlink($path);

            return ['error' => 'o endereço da imagem respondeu vazio.'];
        }

        return $path;
    }
}
