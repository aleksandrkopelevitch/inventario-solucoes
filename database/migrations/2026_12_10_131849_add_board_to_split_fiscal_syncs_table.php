<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which "Monitoramento Digibee" board a read was for (App\Enums\DigibeeBoard):
 * every board keeps its own window, freshness line and poll version. Every
 * read before this one was Split Fiscal's, hence the default.
 *
 * The executions need no such column: a pipeline belongs to one board, so
 * the board's pipeline list already scopes them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('split_fiscal_syncs', function (Blueprint $table) {
            $table->string('board', 32)->default('split-fiscal')->after('id');
            $table->index(['board', 'finished_at']);
        });
    }

    public function down(): void
    {
        Schema::table('split_fiscal_syncs', function (Blueprint $table) {
            $table->dropIndex(['board', 'finished_at']);
            $table->dropColumn('board');
        });
    }
};
