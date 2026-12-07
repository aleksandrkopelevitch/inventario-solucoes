<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The last reading of each page. Its hash is why an unchanged page is not read again. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('watch_page_scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('documentation_page_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('content_hash', 32)->nullable();
            $table->unsignedInteger('items')->default(0);
            $table->json('rejections')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('scanned_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('watch_page_scans');
    }
};
