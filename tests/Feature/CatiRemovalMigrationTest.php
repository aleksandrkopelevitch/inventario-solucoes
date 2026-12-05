<?php

use App\Contracts\Documentable;
use App\Models\DocumentationPage;
use App\Models\Notebook;
use App\Models\User;
use App\Services\DocumentationPageService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

uses(LazilyRefreshDatabase::class);

/*
| The Comitê de Arquitetura module was removed on 2026-12-05. These run its two
| removal migrations against the shape the production database still has: the
| first moves the committee's guidelines and examples into the "CATI — Contexto"
| caderno, the second drops everything else. The old tables and the leader
| column are recreated through their own migrations, since the suite's schema
| has already dropped them.
*/

function recreateCatiContextTables(): void
{
    User::query()->exists(); // boots the lazily refreshed schema

    (require database_path('migrations/2026_08_18_155955_create_cati_guidelines_table.php'))->up();
    (require database_path('migrations/2026_08_18_155956_create_cati_examples_table.php'))->up();
}

it('moves the committee guidelines and examples into the CATI caderno, once', function () {
    recreateCatiContextTables();

    $notebook = Notebook::factory()->create(['name' => 'CATI — Contexto', 'slug' => 'cati-contexto']);
    $intro = app(DocumentationPageService::class)->create($notebook, 'Diretivas');
    $intro->documentation = 'Introdução da seção.';
    $intro->save();

    DB::table('cati_guidelines')->insert([
        ['title' => 'Nuvem alvo', 'slug' => 'nuvem-alvo', 'content' => 'GCP é a nuvem alvo.', 'source' => 'Ata de julho', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ['title' => 'Regra antiga', 'slug' => 'regra-antiga', 'content' => 'Revogada.', 'source' => null, 'is_active' => false, 'created_at' => now(), 'updated_at' => now()],
    ]);
    DB::table('cati_examples')->insert([
        'name'     => 'CATI SKBridge',
        'slug'     => 'cati-skbridge',
        'summary'  => 'Ponte entre o SAP e o SkyMob.',
        'sections' => json_encode(['architecture' => 'Dois firewalls.', 'summary' => 'Integra o SAP.', 'extra_key' => 'Algo a mais.', 'objectives' => '']),
        'tags'     => json_encode(['erp', 'gcp']),
        'source'   => null, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $migration = require database_path('migrations/2026_12_05_115325_move_cati_context_to_notebook.php');
    $migration->up();
    $migration->up();

    $pages = $notebook->pages()->get()->keyBy('title');
    $example = (string) $pages['CATI SKBridge']->documentation;

    expect(Notebook::query()->count())->toBe(1)
        ->and($pages->keys()->sort()->values()->all())->toBe(['CATI SKBridge', 'Diretiva — Regra antiga', 'Diretivas', 'Exemplos', 'Inativos', 'Nuvem alvo'])
        // A section that already existed keeps its own text.
        ->and($pages['Diretivas']->documentation)->toBe('Introdução da seção.')
        ->and($pages['Nuvem alvo']->parent_id)->toBe($pages['Diretivas']->id)
        ->and($pages['Nuvem alvo']->documentation)->toContain('GCP é a nuvem alvo.')->toContain('_Fonte: Ata de julho_')
        ->and($pages['Diretiva — Regra antiga']->parent_id)->toBe($pages['Inativos']->id)
        ->and($pages['CATI SKBridge']->parent_id)->toBe($pages['Exemplos']->id)
        ->and($example)->toStartWith('Ponte entre o SAP e o SkyMob.')
        ->toContain('- **Tags:** `erp`, `gcp`')
        ->not->toContain('## Objetivos')
        // Document order, whatever order the JSON was stored in; an unknown key last.
        ->and(strpos($example, '## Resumo da proposta'))->toBeLessThan(strpos($example, '## Arquitetura de solução'))
        ->and(strpos($example, '## Arquitetura de solução'))->toBeLessThan(strpos($example, '## extra_key'));
});

it('creates the CATI caderno when there is none, and touches nothing when the tables are empty', function () {
    recreateCatiContextTables();
    $migration = require database_path('migrations/2026_12_05_115325_move_cati_context_to_notebook.php');

    $migration->up();
    expect(Notebook::query()->count())->toBe(0);

    DB::table('cati_guidelines')->insert(['title' => 'Nuvem alvo', 'slug' => 'nuvem-alvo', 'content' => 'GCP.', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $migration->up();

    expect(Notebook::query()->sole())
        ->name->toBe('CATI — Contexto')
        ->slug->toBe('cati-contexto');
});

it('deletes the committee files, the leader flag and the committee level, and nothing else', function () {
    Storage::fake('public');
    User::query()->exists();
    (require database_path('migrations/2026_11_03_133327_add_committee_leader_to_users_table.php'))->up();

    $page = DocumentationPage::factory()->create();
    $deck = $page->addMediaFromString('deck')->usingFileName('deck.pptx')->toMediaCollection(Documentable::DOCS_COLLECTION);
    $picture = $page->addMediaFromString('picture')->usingFileName('to-be.png')->toMediaCollection(Documentable::DOCS_COLLECTION);
    $kept = $page->addMediaFromString('kept')->usingFileName('kept.png')->toMediaCollection(Documentable::DOCS_COLLECTION);
    DB::table('media')->where('id', $deck->id)->update(['model_type' => 'App\\Models\\Submission']);
    DB::table('media')->where('id', $picture->id)->update(['model_type' => 'App\\Models\\SubmissionDiagram']);

    $leader = User::factory()->create();
    DB::table('users')->where('id', $leader->id)->update([
        'access'           => json_encode(['catalog' => 'editor', 'committee' => 'editor']),
        'committee_leader' => true,
    ]);
    $committeeOnly = User::factory()->create();
    DB::table('users')->where('id', $committeeOnly->id)->update(['access' => json_encode(['committee' => 'reader'])]);

    expect(file_exists($deck->getPath()))->toBeTrue();

    (require database_path('migrations/2026_12_05_115326_drop_cati_tables.php'))->up();

    expect(Media::query()->pluck('id')->all())->toBe([$kept->id])
        ->and(file_exists($deck->getPath()))->toBeFalse()
        ->and(file_exists($picture->getPath()))->toBeFalse()
        ->and(file_exists($kept->getPath()))->toBeTrue()
        ->and(Schema::hasColumn('users', 'committee_leader'))->toBeFalse()
        ->and(Schema::hasTable('submissions'))->toBeFalse()
        ->and($leader->fresh()->access)->toBe(['catalog' => 'editor'])
        ->and($committeeOnly->fresh()->access)->toBeNull();
});
