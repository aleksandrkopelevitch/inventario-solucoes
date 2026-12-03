<?php

namespace App\Actions\Digibee;

use App\Support\Digibee\Monitor\LogRedactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Writes one Data Streaming batch to a file, redacted, exactly as far as it can
 * be read — the proof of concept behind `POST /services/collector`.
 *
 * Nothing about the batch is assumed, because nothing about it is documented:
 * the body is un-gzipped if it says (or looks) gzipped, then split into the
 * JSON values it concatenates — HEC's format is objects back to back, not an
 * array — and a body that does not split that way is kept as redacted TEXT
 * rather than refused. Each file also records what the request said about
 * itself (encoding, length, user agent, the Authorization scheme), since those
 * are half of what the spec needs.
 *
 * Production payloads carry consumer `Authorization: Basic` credentials and
 * customer CPF/CNPJ, e-mail and phone, so the file is written through
 * `LogRedactor::json()` — each string at its own escaping level, then the
 * whole — and a body that cannot even be decoded is kept as its size and first
 * bytes only, never raw.
 */
final class CaptureDigibeeStreamBatch
{
    /** Request headers worth recording; Authorization is reduced to its scheme. */
    private const HEADERS = [
        'content-type',
        'content-encoding',
        'content-length',
        'user-agent',
        'x-splunk-request-channel',
        'x-forwarded-for',
    ];

    /** Cache keys of the running totals behind `max_bytes`. */
    public const BYTES_KEY = 'digibee-stream-capture:bytes';

    public const DROPPED_KEY = 'digibee-stream-capture:dropped';

    public function __construct(private readonly LogRedactor $redactor) {}

    /**
     * @return string|null the path written on the local disk, or null when the
     *                     capture is past its `max_bytes` and dropped the batch
     */
    public function handle(Request $request, ?string $authScheme): ?string
    {
        $raw = $request->getContent();
        $body = $this->decode($raw, strtolower((string) $request->header('Content-Encoding')));
        $values = $body === null ? null : $this->values($body);
        $length = (int) $request->header('Content-Length');

        $record = [
            'received_at' => now()->utc()->format('Y-m-d\TH:i:s.v\Z'),
            'method'      => $request->method(),
            'path'        => '/' . $request->path(),
            'query'       => $request->query(),
            'auth_scheme' => $authScheme,
            'headers'     => array_filter(
                array_combine(self::HEADERS, array_map(fn (string $name) => $request->header($name), self::HEADERS)),
                fn ($value) => $value !== null,
            ),
            'bytes' => [
                'raw'     => strlen($raw),
                'decoded' => $body === null ? null : strlen($body),
            ],
            // A Content-Length with no body is PHP's `post_max_size` (or the
            // proxy) having discarded it — worth seeing, not a sender quirk.
            'body_missing' => $raw === '' && $length > 0,
            'format'       => match (true) {
                $body === null   => 'undecodable',
                $values === null => 'text',
                default          => 'json-values',
            },
            'value_count' => $values === null ? null : count($values),
        ];

        if ($body === null) {
            $record['first_bytes_hex'] = bin2hex(substr($raw, 0, 16));
        } elseif ($values === null) {
            $record['text'] = $body;
        } else {
            $record['values'] = $values;
        }

        return $this->write($this->redactor->json($record));
    }

    private function write(string $document): ?string
    {
        Cache::add(self::BYTES_KEY, 0);

        $used = (int) Cache::get(self::BYTES_KEY, 0);

        if ($used + strlen($document) > (int) config('services.digibee.stream_capture.max_bytes')) {
            Cache::add(self::DROPPED_KEY, 0);
            Cache::increment(self::DROPPED_KEY);

            Log::warning('Digibee stream capture is full; a batch was acknowledged and dropped.', [
                'used_bytes'    => $used,
                'dropped_total' => (int) Cache::get(self::DROPPED_KEY),
            ]);

            return null;
        }

        $path = sprintf(
            '%s/%s/%s-%s.json',
            config('services.digibee.stream_capture.dir'),
            now()->utc()->format('Y-m-d'),
            now()->utc()->format('His'),
            Str::lower((string) Str::ulid()),
        );

        Storage::disk('local')->put($path, $document);
        Cache::increment(self::BYTES_KEY, strlen($document));

        return $path;
    }

    /** The body as text, or null when it says (or looks) compressed and will not inflate. */
    private function decode(string $raw, string $encoding): ?string
    {
        $gzip = str_contains($encoding, 'gzip') || str_starts_with($raw, "\x1f\x8b");
        $deflate = str_contains($encoding, 'deflate');

        if (! $gzip && ! $deflate) {
            return $raw;
        }

        // Both warn on a bad stream, and a warning is an exception here.
        $decoded = rescue(fn () => $gzip ? gzdecode($raw) : gzuncompress($raw), false, report: false);

        return is_string($decoded) ? $decoded : null;
    }

    /**
     * The JSON values a body concatenates (`{…}{…}`, `{…}\n{…}`, or one array),
     * or null when it is anything else. A scan over the top level only — the
     * depth and string state decide where a value ends, and `json_decode`
     * decides whether it is one.
     *
     * @return list<mixed>|null
     */
    private function values(string $body): ?array
    {
        $values = [];
        $depth = 0;
        $inString = false;
        $escaped = false;
        $start = 0;
        $length = strlen($body);

        for ($i = 0; $i < $length; $i++) {
            $char = $body[$i];

            if ($inString) {
                if ($escaped) {
                    $escaped = false;
                } elseif ($char === '\\') {
                    $escaped = true;
                } elseif ($char === '"') {
                    $inString = false;
                }

                continue;
            }

            if ($char === '"' && $depth > 0) {
                $inString = true;
            } elseif ($char === '{' || $char === '[') {
                if ($depth === 0) {
                    $start = $i;
                }

                $depth++;
            } elseif ($char === '}' || $char === ']') {
                if (--$depth < 0) {
                    return null;
                }

                if ($depth === 0) {
                    $value = json_decode(substr($body, $start, $i - $start + 1), true);

                    if ($value === null) {
                        return null;
                    }

                    $values[] = $value;
                }
            } elseif ($depth === 0 && ! ctype_space($char)) {
                return null;
            }
        }

        return $depth === 0 && $values !== [] ? $values : null;
    }
}
