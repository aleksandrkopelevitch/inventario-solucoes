<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The local copy of the Split Fiscal pipelines' executions that the dashboard
 * reads (`/split-fiscal`), filled every five minutes by `split-fiscal:sync`.
 * One row per Digibee execution, keyed by the platform's own execution key so
 * a re-read is an upsert. Payloads are stored already redacted (LogRedactor).
 * Pruned past the platform's ten-day production log retention.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('split_fiscal_executions', function (Blueprint $table) {
            $table->id();
            $table->string('execution_key', 64)->unique();
            $table->string('pipeline', 120);
            $table->string('pipeline_version', 32)->nullable();
            $table->timestamp('executed_at');
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->string('outcome', 16);
            $table->unsignedInteger('elapsed_ms')->nullable();
            $table->string('reference', 120)->nullable()->index();
            $table->longText('request')->nullable();
            $table->longText('response')->nullable();
            $table->timestamps();

            $table->index(['pipeline', 'executed_at']);
            $table->index('executed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('split_fiscal_executions');
    }
};
