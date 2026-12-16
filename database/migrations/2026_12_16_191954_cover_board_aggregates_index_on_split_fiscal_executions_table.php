<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The board's cards and its activity chart count executions per pipeline over
 * a period, by outcome, time and destination. With only (pipeline,
 * executed_at) indexed, Postgres read every row's heap page — payloads
 * included — to find those three columns: ~1.7 GB for VTEX's three days. The
 * same index widened with them answers the counts from the index alone. It
 * replaces the narrower one, which is its prefix (the feed's ordering still
 * uses it), so the sync's ~200 thousand inserts a day keep one index to update
 * instead of two.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('split_fiscal_executions', function (Blueprint $table) {
            $table->index(['pipeline', 'executed_at', 'outcome', 'elapsed_ms', 'destination'], 'split_fiscal_executions_board_aggregates_index');
            $table->dropIndex(['pipeline', 'executed_at']);
        });
    }

    public function down(): void
    {
        Schema::table('split_fiscal_executions', function (Blueprint $table) {
            $table->index(['pipeline', 'executed_at']);
            $table->dropIndex('split_fiscal_executions_board_aggregates_index');
        });
    }
};
