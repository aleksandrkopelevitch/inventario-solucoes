<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What went wrong in one Split Fiscal execution, in the ERP's own words
 * ("Geral: Título já está pago."), or a return's processing message — the
 * feed's one line and the cards' "principais erros". A column of its own
 * rather than a read of the stored payload, so the board can group by it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('split_fiscal_executions', function (Blueprint $table) {
            $table->string('detail', 255)->nullable()->after('reference');
        });
    }

    public function down(): void
    {
        Schema::table('split_fiscal_executions', function (Blueprint $table) {
            $table->dropColumn('detail');
        });
    }
};
