<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/**
 * Re-derives the stored Split Fiscal executions once more: the main message
 * now carries its cause ("Erro na atualização do pedido — Geral: Nota fiscal
 * já importada! Nota: 6218-98", from the pipeline's `error.body`), and the
 * status code is read from `error.code`. The previous re-derivation may
 * already have run with the generic message alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Artisan::call('split-fiscal:rederive');
    }

    public function down(): void {}
};
