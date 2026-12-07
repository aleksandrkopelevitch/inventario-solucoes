<?php

use App\Enums\AccessModule;
use App\Enums\WatchColumn;
use App\Enums\WatchDismissal;
use App\Enums\WatchPageState;
use App\Enums\WatchRisk;
use App\Models\User;
use App\Models\WatchItem;
use App\Models\WatchMail;
use App\Models\WatchRule;
use App\Services\Watch\DigestBuilder;
use App\Services\Watch\WatchBoard;
use App\Services\Watch\WatchPromptBuilder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

/*
 * What belongs on the board: work that can harm a system, not the inner work of each
 * application. Spec: docs-and-specs/proactive-watch.md §3.5. The call is the model's, so
 * these are about what it may not do: hide in silence, or take away what is on the board.
 */

beforeEach(function () {
    $this->travelTo('2026-12-07 12:00:00');
    $this->editor = User::factory()->editor(AccessModule::Documentation)->create();
});

it('decides by the risk, and keeps what it left out', function (array $item, bool $onBoard, ?WatchColumn $column = null) {
    $created = watchRead(watchPage('Pendente com a equipe: mudar o fluxo até 18/12/2026, a cada 6 meses.'), watchItem($item));
    $card = WatchItem::sole();

    expect($created)->toBe($onBoard ? 1 : 0)
        ->and($card->dismissed_reason)->toBe($onBoard ? null : WatchDismissal::OutOfScope)
        ->and(WatchItem::onBoard()->count())->toBe($onBoard ? 1 : 0)
        ->and(WatchItem::setAside()->count())->toBe($onBoard ? 0 : 1);

    if ($column !== null) {
        expect($card->board_column)->toBe($column);
    }
})->with([
    'a system in use'            => [['risk' => 'system', 'due' => '18/12/2026'], true, WatchColumn::ToDo],
    'exposure'                   => [['risk' => 'exposure'], true],
    'nobody answers'             => [['risk' => 'ownerless'], true],
    'internal'                   => [['risk' => 'internal'], false],
    'internal with a date'       => [['risk' => 'internal', 'due' => '18/12/2026'], false],
    'a project'                  => [['risk' => 'project'], false],
    'a project with a date'      => [['risk' => 'project', 'due' => '18/12/2026'], true],
    'a project, date not proven' => [['risk' => 'project', 'due' => '19/12/2026'], false],
    'a doubt'                    => [['risk' => 'unsure', 'due' => '18/12/2026'], true, WatchColumn::Triage],
    'no answer'                  => [['risk' => null, 'due' => '18/12/2026'], true, WatchColumn::Triage],
    'an unknown answer'          => [['risk' => 'nenhum'], true, WatchColumn::Triage],
    'an expiration is not asked' => [['kind' => 'expiration', 'risk' => 'internal', 'due' => '18/12/2026'], true, WatchColumn::ToDo],
    'nor is a routine'           => [['kind' => 'recurring', 'risk' => 'internal', 'period' => 'a cada 6 meses'], true],
]);

it('takes nothing off the board by itself, and lists what would leave', function () {
    $page = watchPage("Pendente: mudar a tela.\n\nPendente: rever o texto.\n\nPendente: trocar a cor.");
    watchRead($page, watchItem(['title' => 'Tela', 'evidence' => [1]]), watchItem(['title' => 'Texto', 'evidence' => [2]]), watchItem(['title' => 'Cor', 'evidence' => [3]]));
    [$screen, $text, $color] = WatchItem::orderBy('id')->get();
    app(WatchBoard::class)->comment($text, 'Já falei com o time.', $this->editor);

    $again = [watchItem(['evidence' => [1], 'risk' => 'internal']), watchItem(['evidence' => [2], 'risk' => 'internal']), watchItem(['evidence' => [3], 'risk' => 'system'])];
    watchRead($page, ...$again);

    expect(WatchItem::onBoard()->count())->toBe(3)
        ->and(WatchItem::outside()->pluck('id')->all())->toBe([$screen->id]);

    $this->actingAs($this->editor)->get(route('watch.outside'))->assertOk()->assertSee('Ainda no painel (1)')->assertSee('Tela')->assertSee(WatchRisk::Internal->label());
});

it('takes out what the person left ticked, and never asks again about the rest', function () {
    [$goes, $stays, $started, $later] = WatchItem::factory()->count(4)->create(['risk' => WatchRisk::Internal]);
    $real = WatchItem::factory()->create(['risk' => WatchRisk::System]);
    app(WatchBoard::class)->move([$started], WatchColumn::Waiting, $this->editor);

    $this->actingAs(User::factory()->create())->postJson(route('watch.outside.review'), ['shown' => [$goes->id], 'items' => [$goes->id]])->assertForbidden();
    $this->actingAs($this->editor)->postJson(route('watch.outside.review'), [
        'shown' => [$goes->id, $stays->id, $started->id, $real->id],
        'items' => [$goes->id, $started->id, $real->id],
    ])->assertOk()->assertJsonPath('message', '1 item saiu do painel.');

    expect($goes->refresh()->dismissed_reason)->toBe(WatchDismissal::OutOfScope)
        ->and($goes->events()->first()->user_id)->toBe($this->editor->id)
        ->and($stays->refresh())->dismissed_at->toBeNull()->confirmed_at->not->toBeNull()
        ->and($started->refresh()->dismissed_at)->toBeNull()
        ->and($real->refresh())->dismissed_at->toBeNull()->confirmed_at->toBeNull()
        // Arrived after the screen was drawn: not answered for.
        ->and(WatchItem::outside()->pluck('id')->all())->toBe([$later->id]);
});

it('brings back by itself what starts to matter, and says so by mail', function () {
    $page = watchPage('Pendente: definir o plano de retorno.');
    watchRead($page, watchItem(['risk' => 'project']));
    $card = WatchItem::sole();

    WatchMail::query()->create(['weekly' => true, 'subject' => 'x', 'numbers' => [], 'sent_at' => now()]);
    $this->travel(1)->days();

    foreach (['unsure', 'project', 'internal'] as $risk) {
        watchRead($page, watchItem(['risk' => $risk]));
        expect($card->refresh()->dismissed_at)->not->toBeNull();
    }

    expect(app(DigestBuilder::class)->daily())->toBeNull();

    $page->update(['documentation' => "Em produção desde ontem.\n\nPendente: definir o plano de retorno."]);
    watchRead($page, watchItem(['evidence' => [2], 'risk' => 'system']));

    expect(WatchItem::count())->toBe(1)
        ->and($card->refresh())->dismissed_at->toBeNull()->dismissed_reason->toBeNull()->risk->toBe(WatchRisk::System)
        ->and(app(DigestBuilder::class)->daily()->sections[0]['lines'][0]['id'])->toBe($card->id);
});

it('never brings back what a person dismissed, nor what the page concluded', function () {
    $page = watchPage("Pendente: mudar a tela.\n\n- [ ] Pendente: rever o texto");
    watchRead($page, watchItem(['evidence' => [1]]), watchItem(['evidence' => [2], 'risk' => 'internal']));
    [$dismissed, $aside] = WatchItem::orderBy('id')->get();
    app(WatchBoard::class)->dismiss([$dismissed], WatchDismissal::NotATask, null, $this->editor);

    $page->update(['documentation' => "Pendente: mudar a tela.\n\n- [x] Pendente: rever o texto"]);
    watchRead($page, watchItem(['evidence' => [1]]), watchItem(['evidence' => [2]]));

    expect($dismissed->refresh()->dismissed_at)->not->toBeNull()->and($aside->refresh()->dismissed_at)->not->toBeNull();
});

it('stops listing what left the page, and lists it again if it returns', function () {
    $page = watchPage($text = 'Pendente: mudar a tela.');
    watchRead($page, watchItem(['risk' => 'internal']));

    $page->update(['documentation' => 'Nada por fazer.']);
    watchRead($page);
    expect(WatchItem::sole()->page_state)->toBe(WatchPageState::Vanished)->and(WatchItem::setAside()->count())->toBe(0);

    $page->update(['documentation' => $text]);
    watchRead($page, watchItem(['risk' => 'internal']));
    expect(WatchItem::setAside()->count())->toBe(1)->and(WatchItem::count())->toBe(1);
});

it('is undone by a person for good', function () {
    $page = watchPage('Pendente: mudar a tela.');
    watchRead($page, watchItem(['risk' => 'internal']));
    $card = WatchItem::sole();

    $this->actingAs($this->editor)->getJson(route('watch.index', ['filter' => ['state' => 'dismissed']]))->assertOk()->assertDontSee($card->title);
    $this->get(route('watch.outside'))->assertSee('Fora do painel (1)')->assertSee($card->title);
    $this->postJson(route('watch.restore', $card))->assertOk();
    watchRead($page, watchItem(['risk' => 'internal']));

    expect($card->refresh()->dismissed_at)->toBeNull()->and(WatchItem::outside()->count())->toBe(0);
});

it('is not a reason a person may give, nor something a rule brings to the board', function () {
    $page = watchPage('Pendente: mudar a tela.');
    $rule = WatchRule::query()->create(['text' => 'Telas não.', 'kind' => 'task', 'scope' => 'page', 'notebook_id' => $page->notebook_id, 'documentation_page_id' => $page->id, 'example' => 'x']);
    watchRead($page, watchItem(['risk' => 'internal', 'rule' => $rule->id]));

    expect(WatchItem::sole())->dismissed_by_rule_id->toBeNull()->dismissed_reason->toBe(WatchDismissal::OutOfScope);

    $this->actingAs($this->editor)->postJson(route('watch.dismiss', WatchItem::factory()->create()), ['reason' => 'out_of_scope'])->assertStatus(422);
});

it('tells the model every answer the code knows', function () {
    $prompt = (new WatchPromptBuilder)->systemPrompt();

    foreach (WatchRisk::cases() as $risk) {
        expect($prompt)->toContain("- `{$risk->value}`:");
    }
});

it('shows in the reports what would stay out', function () {
    Storage::fake('local');
    $page = watchPage("Pendente: mudar a tela.\n\nPendente: trocar a senha.");
    watchRead($page, watchItem(['evidence' => [1]]), watchItem(['evidence' => [2]]));
    fakeWatchModel(watchReply(watchItem(['title' => 'Mudar a tela', 'evidence' => [1], 'risk' => 'internal']), watchItem(['title' => 'Trocar a senha', 'evidence' => [2], 'risk' => 'exposure'])));

    $this->artisan('watch:evaluate')->assertSuccessful();
    $this->artisan('watch:scan --dry-run --fresh')->assertSuccessful();

    [$scan, $evaluate] = collect(Storage::disk('local')->files('watch'))->sort()->map(fn ($file) => Storage::disk('local')->get($file))->values()->all();
    $line = '**Mudar a tela** · ' . WatchRisk::Internal->label();

    expect($evaluate)->toContain('| No painel, e fora do critério | 1 |')->toContain('| Não encontrados desta vez | 0 |')->toContain($line)
        ->and($scan)->toContain('| Fora do critério | 1 |')->toContain('Mudar a tela (' . WatchRisk::Internal->label() . ')')
        ->and(WatchItem::onBoard()->count())->toBe(2);
});
