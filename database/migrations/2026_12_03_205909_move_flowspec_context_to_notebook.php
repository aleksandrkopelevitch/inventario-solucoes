<?php

use App\Actions\Digibee\MoveFlowspecContextToNotebook;
use Illuminate\Database\Migrations\Migration;

/**
 * A data migration, run once on deploy, BEFORE the Especialista's tables are
 * dropped (the next migration): its guidelines and examples become pages of
 * the context caderno the `get_digibee_flowspec_*` MCP tools read. See
 * MoveFlowspecContextToNotebook.
 *
 * Nothing to undo: the tables it read are gone after the next migration, and
 * the caderno is ordinary documentation from here on.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(MoveFlowspecContextToNotebook::class)->handle();
    }

    public function down(): void {}
};
