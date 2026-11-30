<?php

namespace App\Support\Media;

use App\Support\Http\GuardedDownload;
use Spatie\MediaLibrary\Downloaders\Downloader;

/**
 * What `addMediaFromUrl()` downloads through (`media-library.media_downloader`).
 *
 * Spatie's default is a bare `fopen()`, which follows redirects without asking
 * anybody — so `PublicUrl` on the request checked the address a person pasted
 * and nothing after it. On 2026-11-29 production was probed exactly that way
 * (public redirectors pointing at 127.0.0.1, 169.254.169.254, gopher:// and
 * file://). This hands the download to `GuardedDownload`, which re-checks
 * every hop.
 *
 * The ceiling is the library's own `max_file_size`, the one Spatie would apply
 * after the download anyway; reading no further than it is what keeps a pasted
 * URL from filling the disk first.
 */
final class GuardedMediaDownloader implements Downloader
{
    public function getTempFile(string $url): string
    {
        $result = GuardedDownload::toTemporaryFile($url, (int) config('media-library.max_file_size'), timeout: 30);

        if (is_array($result)) {
            throw RefusedDownload::because($url, $result['error']);
        }

        return $result;
    }
}
