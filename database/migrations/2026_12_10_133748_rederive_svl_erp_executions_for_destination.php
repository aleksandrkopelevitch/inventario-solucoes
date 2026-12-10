<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/**
 * A data migration, run once on deploy: the SVL ⇄ ERP executions already
 * stored were read before the board knew which ERP serves which store. The
 * sync re-reads only the last few minutes, so `digibee-board:rederive`
 * fills `destination` from what is stored — no Digibee session needed.
 *
 * Nothing to undo: the rows are re-derived, not reshaped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Artisan::call('digibee-board:rederive', ['board' => 'svl-erp']);
    }

    public function down(): void {}
};
