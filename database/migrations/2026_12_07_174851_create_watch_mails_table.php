<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every mail the watch sent. The last one says what is new since, and the last
 * weekly one holds the numbers this week's are compared with.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('watch_mails', function (Blueprint $table) {
            $table->id();
            $table->boolean('weekly');
            $table->string('subject');
            $table->json('numbers');
            $table->timestamp('sent_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('watch_mails');
    }
};
