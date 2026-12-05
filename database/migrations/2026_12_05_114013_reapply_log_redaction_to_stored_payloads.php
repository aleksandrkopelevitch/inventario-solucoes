<?php

use App\Support\Digibee\Monitor\LogRedactor;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Runs the widened LogRedactor (2026-12-05) over what the old one already
 * stored, because redaction happens once, on the way in: a key it missed
 * (`accessToken`, `clientSecret`, `api-key`, a numeric password, a Java map's
 * `apikey=`) stays in the stored text until something rewrites it.
 *
 * - Split Fiscal payloads, the one surface people outside Leo read (its magic
 *   link serves an execution's request and response).
 * - The Digibee log reports the MCP saves (kept ten days) and the Data
 *   Streaming capture's files, both on the private disk.
 *
 * Through the query builder, so no model event or timestamp moves, and a row
 * or file is written only when its text actually changed. Files are rewritten
 * in place; the deploy's `chown -R www-data storage` runs after `migrate`.
 */
return new class extends Migration
{
    public function up(): void
    {
        $redactor = new LogRedactor;

        if (Schema::hasTable('split_fiscal_executions')) {
            DB::table('split_fiscal_executions')
                ->select(['id', 'request', 'response', 'detail'])
                ->lazyById(200)
                ->each(function (object $row) use ($redactor) {
                    $changes = [];

                    foreach (['request', 'response', 'detail'] as $column) {
                        if (is_string($row->{$column}) && ($redacted = $redactor->redact($row->{$column})) !== $row->{$column}) {
                            $changes[$column] = $column === 'detail' ? mb_substr($redacted, 0, 255) : $redacted;
                        }
                    }

                    if ($changes !== []) {
                        DB::table('split_fiscal_executions')->where('id', $row->id)->update($changes);
                    }
                });
        }

        $disk = Storage::disk('local');
        $files = [
            ...$disk->files('digibee-logs/reports'),
            ...$disk->allFiles((string) config('services.digibee.stream_capture.dir')),
        ];

        foreach ($files as $file) {
            if (! str_ends_with($file, '.json') || ($text = $disk->get($file)) === null) {
                continue;
            }

            if (($redacted = $redactor->redact($text)) !== $text) {
                $disk->put($file, $redacted);
            }
        }
    }

    /** Nothing to undo: a value masked is not stored anywhere to put back. */
    public function down(): void {}
};
