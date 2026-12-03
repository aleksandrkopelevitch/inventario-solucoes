<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/**
 * A data migration, run once on deploy: `LogRedactor` now masks a credential
 * in a URL query string (`?apikey=…`), which the Data Streaming capture of
 * 2026-12-03 found the platform echoing in an execution's `absoluteURI`. The
 * Split Fiscal rows are redacted when they are written, and the magic link
 * serves them, so rows written before the rule must be re-redacted from what
 * is stored — `split-fiscal:rederive`, no Digibee session needed.
 *
 * Nothing to undo: the rows are re-derived, not reshaped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Artisan::call('split-fiscal:rederive');
    }

    public function down(): void {}
};
