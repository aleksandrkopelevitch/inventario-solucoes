<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What an item is about, in the words of whoever works on it. Never moves an item. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('watch_labels', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40);
            // The folded name: "Fiscal" and "fiscal" are one label.
            $table->string('folded', 40)->unique();
            $table->string('color', 12);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('watch_labels');
    }
};
