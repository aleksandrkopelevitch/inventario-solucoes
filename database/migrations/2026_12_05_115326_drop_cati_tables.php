<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * The Comitê de Arquitetura module (`/submissions`) was removed on 2026-12-05:
 * the committee's process becomes a skill or an MCP tool that reads the
 * "CATI — Contexto" caderno (its guidelines and examples were moved there by
 * the previous migration). The submissions themselves go with the module,
 * by decision, with no archive.
 *
 * - The material and the four pictures a submission carried are MediaLibrary
 *   media owned by `App\Models\Submission` and `App\Models\SubmissionDiagram`,
 *   classes that no longer exist. They are deleted through the Media model,
 *   whose observer removes the files from disk, before the rows that pointed
 *   at them. By id, not by offset: deleting while paging by offset skips rows.
 *   A TO BE picture an approval published was COPIED into its page's own
 *   media, so the documentation keeps it.
 * - `users.committee_leader` goes, and so does the `committee` level in
 *   `users.access` — the levels migration wrote it explicitly on every account
 *   that existed then, and a key for a module that does not exist is a level
 *   nobody can see or change.
 * - The deck renderer's scratch directory is removed.
 *
 * Not reversible: the feature is gone, not paused.
 */
return new class extends Migration
{
    public function up(): void
    {
        Media::query()
            ->whereIn('model_type', ['App\\Models\\Submission', 'App\\Models\\SubmissionDiagram'])
            ->lazyById()
            ->each(fn (Media $media) => $media->delete());

        Schema::dropIfExists('submission_messages');
        Schema::dropIfExists('submission_chats');
        Schema::dropIfExists('submission_sources');
        Schema::dropIfExists('submission_sections');
        Schema::dropIfExists('submission_diagrams');
        Schema::dropIfExists('submissions');
        Schema::dropIfExists('cati_examples');
        Schema::dropIfExists('cati_guidelines');

        if (Schema::hasColumn('users', 'committee_leader')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('committee_leader');
            });
        }

        DB::table('users')
            ->whereNotNull('access')
            ->select(['id', 'access'])
            ->lazyById(200)
            ->each(function (object $user) {
                $access = json_decode((string) $user->access, true);

                if (! is_array($access) || ! array_key_exists('committee', $access)) {
                    return;
                }

                unset($access['committee']);

                // An empty set is stored as null, like User::setAccessLevel().
                DB::table('users')->where('id', $user->id)->update([
                    'access' => $access === [] ? null : json_encode($access),
                ]);
            });

        File::deleteDirectory(storage_path('app/cati-decks'));
    }

    public function down(): void {}
};
