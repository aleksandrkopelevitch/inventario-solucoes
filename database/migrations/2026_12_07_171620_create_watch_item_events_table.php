<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** An item's history, comments included. No user means iSol did it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('watch_item_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('watch_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 16);
            $table->text('text');
            $table->timestamp('created_at');

            $table->index(['watch_item_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('watch_item_events');
    }
};
