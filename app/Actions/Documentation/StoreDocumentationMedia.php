<?php

namespace App\Actions\Documentation;

use App\Contracts\Documentable;
use App\Support\Media\RefusedDownload;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileCannotBeAdded;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileIsTooBig;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileNameNotAllowed;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileUnacceptableForCollection;
use Spatie\MediaLibrary\MediaCollections\Exceptions\MimeTypeNotAllowed;
use Spatie\MediaLibrary\MediaCollections\Exceptions\UnreachableUrl;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Stores a file the documentation editor sent, or the image behind a URL it
 * pasted, in the page's `docs` collection.
 *
 * Its reason to exist is what happens when the FILE is the problem. The
 * request validates what it can see before anything is downloaded; what only
 * the download reveals — the address answered 404, the body is HTML rather
 * than a picture, a redirect pointed inside the network, the name ends in
 * `.php` — Spatie reports by throwing, and those exceptions reached the
 * central handler as a 500 and an ERROR in the log (33 of them on 2026-11-29).
 * They are the person's input being refused, so they become the same 422 the
 * request's own rules answer with.
 *
 * Only those. A missing disk or an unwritable directory is also a
 * `FileCannotBeAdded`, and that one is the server's fault: it stays a 500.
 */
final class StoreDocumentationMedia
{
    /** What a pasted URL may turn out to be. A FILE's types are the request's `mimes` rule. */
    public const URL_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml'];

    public function handle(Documentable $model, ?UploadedFile $file, ?string $url): Media
    {
        try {
            $adder = $url !== null
                ? $model->addMediaFromUrl($url, ...self::URL_TYPES)
                : $model->addMedia($file);

            return $adder->toMediaCollection(Documentable::DOCS_COLLECTION);
        } catch (UnreachableUrl|MimeTypeNotAllowed|FileNameNotAllowed|FileIsTooBig|FileUnacceptableForCollection $e) {
            throw ValidationException::withMessages([
                $url !== null ? 'url' : 'file' => self::message($e),
            ]);
        }
    }

    private static function message(FileCannotBeAdded $e): string
    {
        return match (true) {
            $e instanceof RefusedDownload    => 'Não foi possível baixar a imagem: ' . lcfirst($e->reason),
            $e instanceof UnreachableUrl     => 'Não foi possível baixar a imagem desse endereço.',
            $e instanceof MimeTypeNotAllowed => 'O endereço não devolveu uma imagem. Use JPEG, PNG, GIF, WebP ou SVG.',
            $e instanceof FileNameNotAllowed => 'Esse nome de arquivo não é permitido.',
            $e instanceof FileIsTooBig       => 'O arquivo passa do tamanho máximo permitido.',
            default                          => 'Esse arquivo não é aceito na documentação.',
        };
    }
}
