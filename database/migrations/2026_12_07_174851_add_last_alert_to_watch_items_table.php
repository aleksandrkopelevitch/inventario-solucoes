<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The last deadline warning mailed about an item, date included ("2026-12-18:d7"),
 * so each one is said once and a new date starts over (App\Support\Watch\DueStep).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('watch_items', function (Blueprint $table) {
            $table->string('last_alert', 24)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('watch_items', function (Blueprint $table) {
            $table->dropColumn('last_alert');
        });
    }
};
