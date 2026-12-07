<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whether the proactive watch reads a caderno. The ones that start off are vendor
 * docs, data catalogs, retired material and drafts (the user, 2026-12-07); an admin
 * switches any of them on the "Cadernos acompanhados" tab.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notebooks', function (Blueprint $table) {
            $table->boolean('watch_enabled')->default(true);
        });

        DB::table('notebooks')->whereIn('slug', [
            'digibee-documentacao-da-plataforma',
            'dados-bigquery-gcp',
            'google-cloud-platform-gcp',
            'integracoes-leo-360',
            'integracoes-sap-leo-360',
            'rascunho',
        ])->update(['watch_enabled' => false]);
    }

    public function down(): void
    {
        Schema::table('notebooks', function (Blueprint $table) {
            $table->dropColumn('watch_enabled');
        });
    }
};
