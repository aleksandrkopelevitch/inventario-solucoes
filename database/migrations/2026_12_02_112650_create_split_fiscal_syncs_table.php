<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per read of the Split Fiscal pipelines — by the schedule or by the
 * dashboard's "Atualizar agora" button. What the board's freshness line reads,
 * where the next run's window starts, and the record of every read made with
 * the server's Digibee session.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('split_fiscal_syncs', function (Blueprint $table) {
            $table->id();
            $table->string('trigger', 16);
            // Who pressed the button; null for the schedule and the magic link.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('window_from');
            $table->timestamp('window_to');
            $table->unsignedInteger('fetched')->default(0);
            $table->boolean('truncated')->default(false);
            $table->text('error')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('split_fiscal_syncs');
    }
};
