<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What people taught the watch: "this is not a task", in a sentence, and where it holds. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('watch_rules', function (Blueprint $table) {
            $table->id();
            $table->text('text');
            $table->string('kind', 20);
            $table->string('scope', 20);
            // Where it was taught. The scope says how far from there it reaches.
            $table->foreignId('notebook_id')->constrained()->cascadeOnDelete();
            $table->foreignId('documentation_page_id')->nullable()->constrained()->nullOnDelete();
            $table->text('example');
            $table->json('counter_examples');
            $table->foreignId('source_item_id')->nullable()->constrained('watch_items')->nullOnDelete();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('disabled_at')->nullable();
            $table->foreignId('disabled_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('watch_rules');
    }
};
