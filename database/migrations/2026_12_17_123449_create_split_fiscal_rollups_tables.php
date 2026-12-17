<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the "Monitoramento Digibee" boards' cards and chart count, per pipeline
 * and five-minute bucket, recomputed from `split_fiscal_executions` after each
 * read (`RollUpSplitFiscalExecutions`). VTEX's stock and price run ~3.9
 * million times a day: counted from the executions on every render, the cards
 * took seconds, and those two keep their single executions for 24 hours only
 * while their counts stay for the board's three days.
 *
 * Errors by family are a table of their own: a row there is an error already
 * counted in `split_fiscal_rollups`, so neither table's sum can count one
 * twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('split_fiscal_rollups', function (Blueprint $table) {
            $table->id();
            $table->string('pipeline', 120);
            $table->timestamp('bucket_at');
            $table->string('outcome', 16);
            $table->string('destination', 32)->nullable();
            $table->unsignedInteger('executions');
            $table->unsignedBigInteger('elapsed_sum');
            $table->unsignedInteger('elapsed_count');

            $table->index(['pipeline', 'bucket_at']);
        });

        Schema::create('split_fiscal_error_rollups', function (Blueprint $table) {
            $table->id();
            $table->string('pipeline', 120);
            $table->timestamp('bucket_at');
            $table->string('family', 255);
            $table->unsignedInteger('executions');

            $table->index(['pipeline', 'bucket_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('split_fiscal_error_rollups');
        Schema::dropIfExists('split_fiscal_rollups');
    }
};
