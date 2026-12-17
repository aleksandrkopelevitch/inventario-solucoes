<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/**
 * A data migration, run once on deploy: the boards' cards and chart read the
 * five-minute rollup from now on, and the sync only counts the windows it
 * reads. Every board's stored executions are counted into it here, or the
 * boards would show only what was read since the deploy.
 *
 * Nothing to undo: dropping the tables (the previous migration) drops the counts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Artisan::call('digibee-board:rollup');
    }

    public function down(): void {}
};
