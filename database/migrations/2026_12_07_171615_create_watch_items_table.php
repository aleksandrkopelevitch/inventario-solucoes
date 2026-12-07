<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the proactive watch put on the board, one row per thing somebody has to
 * do (docs-and-specs/proactive-watch.md §5). The page owns the facts (evidence,
 * `source_*`); people own the work (column, owners, labels, the review columns).
 *
 * `fingerprint`, `line_key` and `evidence_hashes` are how a rescan finds the row
 * again. Not the title: the model words it anew on every reading (§4.5).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('watch_items', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 24);
            $table->string('statement', 16);
            $table->string('origin', 12);
            $table->string('board_column', 16);
            $table->string('title');

            $table->foreignId('documentation_page_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('solution_id')->nullable()->constrained()->nullOnDelete();
            $table->text('section_anchor')->nullable();
            $table->text('section')->nullable();
            $table->text('evidence')->nullable();
            $table->json('evidence_hashes')->nullable();
            $table->string('fingerprint', 32)->nullable();
            $table->string('line_key', 32)->nullable();
            $table->json('impact')->nullable();
            $table->json('instructions')->nullable();
            $table->json('contacts')->nullable();
            $table->text('source_note')->nullable();
            $table->text('source_status')->nullable();
            $table->text('source_owner')->nullable();
            $table->boolean('source_names_someone')->default(false);
            $table->string('page_state', 12);

            // `due_at` is the date in force; `source_due_at` the one the page states.
            $table->timestamp('due_at')->nullable();
            $table->string('due_precision', 8)->nullable();
            $table->timestamp('source_due_at')->nullable();
            $table->unsignedSmallInteger('period_every')->nullable();
            $table->string('period_unit', 8)->nullable();
            // What "possibly old" is computed from, every time it is asked.
            $table->timestamp('page_newest_at')->nullable();
            $table->boolean('page_retired')->default(false);

            $table->foreignId('previous_item_id')->nullable()->constrained('watch_items')->nullOnDelete();
            $table->foreignId('joined_to_id')->nullable()->constrained('watch_items')->nullOnDelete();

            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('kept_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('dismissed_at')->nullable();
            $table->string('dismissed_reason', 16)->nullable();
            $table->text('dismissed_note')->nullable();
            $table->timestamps();

            $table->index(['documentation_page_id', 'fingerprint']);
            $table->index(['board_column', 'due_at']);
            $table->index('previous_item_id');
            $table->index('joined_to_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('watch_items');
    }
};
