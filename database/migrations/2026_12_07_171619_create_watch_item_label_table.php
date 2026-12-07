<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('watch_item_label', function (Blueprint $table) {
            $table->foreignId('watch_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('watch_label_id')->constrained()->cascadeOnDelete();
            $table->primary(['watch_item_id', 'watch_label_id']);
            $table->index('watch_label_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('watch_item_label');
    }
};
