<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * The Especialista em Integrações was removed on 2026-12-03: flowSpecs are
 * written by the person's own agent through the MCP, which reads the house
 * context from a caderno (moved there by the previous migration). Its
 * conversations, attachments and pipeline runs go with it.
 *
 * The files attached to a conversation are MediaLibrary media owned by
 * `App\Models\FlowspecChat`, a class that no longer exists — they are deleted
 * through the Media model, whose observer removes the files from disk, before
 * the rows that pointed at them.
 *
 * Not reversible: the feature is gone, not paused.
 */
return new class extends Migration
{
    public function up(): void
    {
        Media::query()
            ->where('model_type', 'App\\Models\\FlowspecChat')
            ->each(fn (Media $media) => $media->delete());

        Schema::dropIfExists('pipeline_runs');
        Schema::dropIfExists('flowspec_attachments');
        Schema::dropIfExists('flowspec_messages');
        Schema::dropIfExists('flowspec_chats');
        Schema::dropIfExists('flowspec_examples');
        Schema::dropIfExists('flowspec_guidelines');
    }

    public function down(): void {}
};
