<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which system really answered one execution, when a board routes a call to
 * one of several (SVL ⇄ ERP: a store below 2000 is served by the SAP, from
 * 2000 on by Viasoft Construshow — the store is the request's PARTNER_ID). A
 * column rather than a read of the stored payload, so the feed shows it, the
 * cards count it and the filter matches it. Null on a board without routing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('split_fiscal_executions', function (Blueprint $table) {
            $table->string('destination', 32)->nullable()->after('outcome');
        });
    }

    public function down(): void
    {
        Schema::table('split_fiscal_executions', function (Blueprint $table) {
            $table->dropColumn('destination');
        });
    }
};
