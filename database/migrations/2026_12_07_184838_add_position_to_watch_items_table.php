<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Where a person put the card in its column. Null until somebody does: those come first, by date. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('watch_items', function (Blueprint $table) {
            $table->unsignedInteger('position')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('watch_items', function (Blueprint $table) {
            $table->dropColumn('position');
        });
    }
};
