<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The rule that keeps an item off the board. What a rule holds is the items that point at it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('watch_items', function (Blueprint $table) {
            $table->foreignId('dismissed_by_rule_id')->nullable()->index()->constrained('watch_rules')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('watch_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dismissed_by_rule_id');
        });
    }
};
