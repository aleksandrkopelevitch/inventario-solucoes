<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/**
 * A data migration, run once on deploy: the Split Fiscal executions the first
 * version stored were read with rules that missed the ERP's message, built a
 * bare "6218" as the reference and kept the NF-e XML. The sync re-reads only
 * the last few minutes, so those rows would stay that way until pruned ten
 * days later. `split-fiscal:rederive` applies the current rules to them from
 * what is stored — no Digibee session needed.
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
