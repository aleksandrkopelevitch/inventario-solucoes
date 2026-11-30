<?php

namespace App\Support\Media;

use Spatie\MediaLibrary\MediaCollections\Exceptions\UnreachableUrl;

/**
 * An `UnreachableUrl` that knows WHY — a refused hop, an HTTP status, a body
 * past the ceiling — as a PT-BR fragment the person can be shown
 * (`StoreDocumentationMedia`). Spatie's own carries only the URL, in English.
 *
 * Extends `UnreachableUrl` so anything catching the library's exception still
 * catches this one.
 */
final class RefusedDownload extends UnreachableUrl
{
    public string $reason = '';

    public static function because(string $url, string $reason): self
    {
        $exception = new self("Url `{$url}` cannot be reached: {$reason}");
        $exception->reason = $reason;

        return $exception;
    }
}
