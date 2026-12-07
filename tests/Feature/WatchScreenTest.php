<?php

use App\Enums\AccessLevel;
use App\Enums\AccessModule;
use App\Enums\WatchColumn;
use App\Enums\WatchDismissal;
use App\Enums\WatchKind;
use App\Enums\WatchPageState;
use App\Models\DocumentationPage;
use App\Models\Person;
use App\Models\Solution;
use App\Models\User;
use App\Models\WatchItem;
use App\Models\WatchLabel;
use App\Services\Watch\WatchBoard;
use App\View\Components\Watch\Board;
use App\View\Components\Watch\ItemPanel;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

/* "Acompanhamento": who sees it, what it shows and what can be done on it. */

beforeEach(function () {
    $this->travelTo('2026-12-07 12:00:00');
    $this->editor = User::factory()->editor(AccessModule::Documentation)->create();
});

function watchSlot($response, string $id): string
{
    return collect($response->json('updatableSlots'))->firstWhere('id', $id)['content'] ?? '';
}

it('is read by whoever reads the documentation and worked on by whoever edits it', function () {
    $item = WatchItem::factory()->create();
    $reader = User::factory()->create();
    $reader->setAccessLevel(AccessModule::Documentation, AccessLevel::Reader);
    $reader->save();

    $this->actingAs($reader)->get(route('watch.index'))->assertOk()->assertSee($item->title)->assertDontSee('Novo item');
    $this->getJson(route('watch.show', $item))->assertOk()->assertDontSee('Mover para');

    foreach (['move', 'confirm', 'dismiss', 'restore', 'keep', 'comment', 'join', 'separate'] as $action) {
        $this->postJson(route("watch.{$action}", $item))->assertForbidden();
    }
    $this->patchJson(route('watch.update', $item))->assertForbidden();
    $this->postJson(route('watch.store'))->assertForbidden();
    $this->postJson(route('watch.move-selection'))->assertForbidden();
    $this->postJson(route('watch.stale.page', $item->page))->assertForbidden();
    $this->getJson(route('watch.owners', ['q' => 'ana']))->assertForbidden();
    $this->get(route('watch.notebooks'))->assertForbidden();
});

it('shows each kind of row, the checklist and the flags', function () {
    $page = DocumentationPage::factory()->create(['title' => 'Riscos e perguntas']);
    WatchItem::factory()->count(3)->question()->for($page, 'page')->create();
    WatchItem::factory()->in(WatchColumn::ToDo)->create(['title' => 'Atualizar o SIAC', 'due_at' => '2026-12-18 12:00:00', 'due_precision' => 'day']);
    WatchItem::factory()->in(WatchColumn::ToDo)->create(['title' => 'Renovar o token', 'kind' => WatchKind::Expiration, 'due_at' => '2026-12-04 12:00:00', 'due_precision' => 'day'])
        ->forceFill(['page_state' => WatchPageState::Vanished])->save();

    $this->actingAs($this->editor)->get(route('watch.index'))->assertOk()
        ->assertSeeInOrder(['3 perguntas em aberto', 'Riscos e perguntas', 'Renovar o token', 'Sumiu da página', 'venceu há 3 dias', 'Atualizar o SIAC', '18/12/2026', 'em 11 dias'])
        ->assertSee('1 vencido');
});

it('does not call overdue what is due today', function () {
    WatchItem::factory()->in(WatchColumn::ToDo)->create(['due_at' => '2026-12-07 09:00:00', 'due_precision' => 'day']);

    $this->actingAs($this->editor)->get(route('watch.index'))->assertSee('hoje')->assertDontSee('1 vencido');
});

it('filters by every field, and folds accents', function (array $filter, array $titles) {
    $owner = Person::factory()->create(['id' => 900, 'name' => 'Juciane Silva']);
    $task = WatchItem::factory()->create(['title' => 'Solução do SIAC', 'due_at' => '2026-12-18 12:00:00', 'due_precision' => 'day']);
    app(WatchBoard::class)->assign($task, [$owner->id], admin());
    app(WatchBoard::class)->label($task, ['Fiscal'], admin());
    WatchItem::factory()->create(['title' => 'Token vencido', 'kind' => WatchKind::Expiration, 'due_at' => '2026-12-01 12:00:00', 'due_precision' => 'day']);
    WatchItem::factory()->create(['title' => 'Sem data', 'evidence' => 'nada']);
    WatchItem::factory()->create(['title' => 'Jogado fora'])->forceFill(['dismissed_at' => now(), 'dismissed_reason' => WatchDismissal::NotATask])->save();

    $html = watchSlot($this->actingAs($this->editor)->getJson(route('watch.index', ['filter' => $filter]))->assertOk(), Board::DOM_ID);

    foreach (['Solução do SIAC', 'Token vencido', 'Sem data<', 'Jogado fora'] as $title) {
        expect(str_contains($html, rtrim($title, '<') . '</span>') && preg_match('/text-ink">' . preg_quote(rtrim($title, '<'), '/') . '</u', $html) === 1)
            ->toBe(in_array(rtrim($title, '<'), $titles, true), $title);
    }
})->with([
    'nothing'   => [[], ['Solução do SIAC', 'Token vencido', 'Sem data']],
    'accents'   => [['search' => 'solucao'], ['Solução do SIAC']],
    'a person'  => [['search' => 'juciane'], ['Solução do SIAC']],
    'kind'      => [['kind' => 'expiration'], ['Token vencido']],
    'owner'     => [['owner' => 900], ['Solução do SIAC']],
    'no owner'  => [['missing' => 'owner'], ['Token vencido', 'Sem data']],
    'no date'   => [['missing' => 'date'], ['Sem data']],
    'overdue'   => [['due' => 'overdue'], ['Token vencido']],
    'next 30'   => [['due' => '30'], ['Solução do SIAC']],
    'dismissed' => [['state' => 'dismissed'], ['Jogado fora']],
]);

it('moves an item, keeps the filters and writes who did it', function () {
    [$item, $other] = WatchItem::factory()->count(2)->create();

    $response = $this->actingAs($this->editor)
        ->postJson(route('watch.move', ['item' => $item, 'column' => 'waiting', 'filter' => ['search' => $item->title]]))
        ->assertOk();

    expect($item->refresh()->board_column)->toBe(WatchColumn::Waiting)
        ->and($item->events->first())->text->toBe('Movido para Aguardando terceiros')->user_id->toBe($this->editor->id)
        ->and(watchSlot($response, Board::DOM_ID))->toContain($item->title)->not->toContain($other->title)
        ->and(watchSlot($response, ItemPanel::DOM_ID))->toContain('Movido para Aguardando terceiros');

    $this->postJson(route('watch.move', ['item' => $item, 'column' => 'nope']))->assertStatus(422);
});

it('does not put an item under way with nobody on it', function () {
    $item = WatchItem::factory()->create();

    $this->actingAs($this->editor)->postJson(route('watch.move', ['item' => $item, 'column' => 'in_progress']))->assertStatus(422);
    $this->postJson(route('watch.move-selection', ['column' => 'in_progress']), ['items' => [$item->id]])->assertStatus(422);
    expect($item->refresh()->board_column)->toBe(WatchColumn::Triage);

    app(WatchBoard::class)->assign($item, [Person::factory()->create()->id], $this->editor);
    $this->postJson(route('watch.move', ['item' => $item, 'column' => 'in_progress']))->assertOk();
    expect($item->refresh()->board_column)->toBe(WatchColumn::InProgress);
});

it('puts a dragged card where it was dropped, and keeps the order of the rest', function () {
    $make = fn (string $title, ?string $due = null) => WatchItem::factory()->in(WatchColumn::ToDo)->create(['title' => $title, 'due_at' => $due, 'due_precision' => $due ? 'day' : null]);
    [$late, $soon, $undated] = [$make('C', '2099-02-01 12:00:00'), $make('B', '2099-01-01 12:00:00'), $make('D')];
    $dragged = WatchItem::factory()->create(['title' => 'A']);
    $order = fn () => WatchItem::onBoard()->where('board_column', 'todo')->get()->sortBy(fn (WatchItem $item) => $item->boardOrder())->pluck('title')->join('');
    $drop = fn (WatchItem $item, mixed $before, string $column = 'todo') => $this->postJson(route('watch.move', $item), ['column' => $column, 'before' => $before])->assertOk();

    $this->actingAs($this->editor);
    expect($order())->toBe('BCD');
    $drop($dragged, $late->id);
    expect($order())->toBe('BACD');
    $drop($soon, '');
    expect($order())->toBe('ACDB')->and($soon->events()->count())->toBe(0);
    // The neighbour left meanwhile: last, rather than refused.
    $drop($dragged, 999999);
    expect($order())->toBe('CDBA');

    // What arrives without a place comes first, and leaving a column forgets it.
    $make('N');
    expect($order())->toBe('NCDBA');
    $drop($undated, '', 'done');
    expect($undated->refresh()->position)->toBeNull();
});

it('is dragged only by whoever edits, and always has every column to drop on', function () {
    $item = WatchItem::factory()->create();

    $this->actingAs($this->editor)->get(route('watch.index', ['filter' => ['search' => $item->title]]))->assertOk()
        ->assertSee('data-ak-watch-id="' . $item->id . '"', false)
        ->assertSee('data-ak-watch-column="in_progress"', false);
    $this->actingAs(User::factory()->create())->get(route('watch.index'))->assertOk()->assertDontSee('data-ak-watch-move', false);
});

it('saves owners, labels and a date, and reuses a label whatever its capitals', function () {
    $person = Person::factory()->create(['name' => 'Elaine Cristina']);
    WatchLabel::named('Fiscal');
    $item = WatchItem::factory()->create();

    $this->actingAs($this->editor)->patchJson(route('watch.update', $item), [
        'owners' => [['value' => $person->id, 'label' => 'Elaine Cristina']],
        'labels' => [['value' => 'FISCAL', 'label' => 'FISCAL'], ['value' => 'SIAC', 'label' => 'SIAC']],
        'due'    => '2027-03-18',
    ])->assertOk();

    expect($item->refresh()->owners->modelKeys())->toBe([$person->id])
        ->and($item->labels->pluck('name')->all())->toBe(['Fiscal', 'SIAC'])
        ->and($item->dueLabel())->toBe('18/03/2027')
        ->and($item->board_column)->toBe(WatchColumn::Scheduled);

    // No chip left is an empty set, and a label nobody uses goes away.
    $this->patchJson(route('watch.update', $item), ['due' => ''])->assertOk();
    expect($item->refresh())->due_at->toBeNull()->and($item->owners)->toBeEmpty()->and(WatchLabel::count())->toBe(0);
});

it('does not change a date the page states', function () {
    $item = WatchItem::factory()->create(['due_at' => '2026-12-18 12:00:00', 'source_due_at' => '2026-12-18 12:00:00', 'due_precision' => 'day']);

    $this->actingAs($this->editor)->patchJson(route('watch.update', $item), ['due' => '2027-12-18'])->assertOk();

    expect($item->refresh()->dueLabel())->toBe('18/12/2026');
});

it('dismisses with a reason, and brings back', function () {
    $item = WatchItem::factory()->create();

    $this->actingAs($this->editor)->postJson(route('watch.dismiss', $item))->assertStatus(422);
    $this->postJson(route('watch.dismiss', $item), ['reason' => 'solved', 'note' => 'Feito em novembro'])->assertOk();
    expect(WatchItem::onBoard()->count())->toBe(0)->and($item->events()->first()->text)->toBe('Descartado: Já foi resolvido. Feito em novembro');

    $this->postJson(route('watch.restore', $item))->assertOk();
    expect(WatchItem::onBoard()->count())->toBe(1);
});

it('ticks several questions of a page at once', function () {
    $page = DocumentationPage::factory()->create();
    [$one, $two, $three] = WatchItem::factory()->count(3)->question()->for($page, 'page')->create();

    $this->actingAs($this->editor)->getJson(route('watch.checklist', ['page' => $page, 'column' => 'triage']))->assertOk()->assertSee($three->title);
    $this->postJson(route('watch.move-selection', ['column' => 'done']))->assertStatus(422);
    $this->postJson(route('watch.move-selection', ['column' => 'done']), ['items' => [$one->id, $two->id]])->assertOk();

    expect(WatchItem::open()->pluck('id')->all())->toBe([$three->id]);
});

it('suggests the same work on another page, joins it and separates it', function () {
    $item = WatchItem::factory()->create(['title' => 'Atualizar o SIAC em produção']);
    $twin = WatchItem::factory()->create(['title' => 'Atualizar SIAC em produção nas lojas']);
    $samePage = WatchItem::factory()->for($item->page, 'page')->create(['title' => 'Atualizar o SIAC em produção e avisar']);

    $this->actingAs($this->editor)->getJson(route('watch.show', $item))->assertOk()
        ->assertSee('Pode ser o mesmo trabalho')->assertSee('nas lojas')->assertDontSee('e avisar');

    $this->postJson(route('watch.join', ['item' => $item, 'other' => $item->id]))->assertStatus(422);
    $this->postJson(route('watch.join', ['item' => $item, 'other' => $twin->id]))->assertOk();
    expect(WatchItem::onBoard()->pluck('id')->sort()->values()->all())->toBe([$item->id, $samePage->id]);

    $this->postJson(route('watch.separate', $twin))->assertOk();
    expect(WatchItem::onBoard()->count())->toBe(3);
});

it('answers for a whole old page at once', function () {
    $page = DocumentationPage::factory()->create();
    WatchItem::factory()->count(2)->for($page, 'page')->create(['page_newest_at' => '2026-01-10 12:00:00']);

    $this->actingAs($this->editor)->get(route('watch.stale'))->assertOk()->assertSee($page->title)->assertSee('10/01/2026');
    $this->postJson(route('watch.stale.page', ['page' => $page, 'keep' => 1]))->assertOk();
    expect(WatchItem::onBoard()->count())->toBe(2);

    WatchItem::query()->update(['kept_at' => null]);
    $this->postJson(route('watch.stale.page', ['page' => $page, 'keep' => 0]))->assertOk();
    expect(WatchItem::whereNotNull('dismissed_at')->count())->toBe(2);
});

it('creates an item by hand', function () {
    $this->actingAs($this->editor)->getJson(route('watch.create'))->assertOk();
    $this->postJson(route('watch.store'), ['title' => '', 'kind' => 'task'])->assertStatus(422);
    $this->postJson(route('watch.store'), ['title' => 'x', 'kind' => 'exposed'])->assertStatus(422);
    $this->postJson(route('watch.store'), ['title' => 'Renovar o contrato', 'kind' => 'expiration', 'due' => '2027-06-30', 'instructions' => 'Falar com o jurídico'])->assertOk();

    $item = WatchItem::sole();
    expect($item)->board_column->toBe(WatchColumn::Scheduled)->instructions->toBe(['Falar com o jurídico'])->created_by_id->toBe($this->editor->id);
    $this->getJson(route('watch.show', $item))->assertOk()->assertSee('Criado');
});

it('lists the solutions without an owner only to whoever may open the catalog', function () {
    $solution = Solution::factory()->create(['status' => 'active', 'name' => 'Sistema Órfão']);
    $item = WatchItem::factory()->manual()->create(['kind' => WatchKind::OwnerlessSolutions]);

    $this->actingAs(admin())->getJson(route('watch.show', $item))->assertSee($solution->slug);

    $this->editor->setAccessLevel(AccessModule::Catalog, AccessLevel::None);
    $this->editor->save();
    $this->actingAs($this->editor)->getJson(route('watch.show', $item))->assertOk()->assertDontSee($solution->slug);
});

it('finds people to answer for an item without opening the catalog', function () {
    Person::factory()->create(['name' => 'Conceição Araújo', 'email' => 'segredo@example.com']);

    $response = $this->actingAs($this->editor)->getJson(route('watch.owners', ['q' => 'conceicao']))->assertOk()->assertJsonPath('results.0.name', 'Conceição Araújo');
    expect($response->getContent())->not->toContain('segredo');
});

it('lets an admin choose which cadernos are read', function () {
    $item = WatchItem::factory()->create();
    $notebook = $item->page->notebook;

    $this->actingAs($this->editor)->patchJson(route('watch.notebooks.update', $notebook), ['enabled' => '0'])->assertForbidden();

    $this->actingAs(admin())->get(route('watch.notebooks'))->assertOk()->assertSee($notebook->name)->assertSee('ainda não lido');
    $this->patchJson(route('watch.notebooks.update', $notebook), ['enabled' => '0'])->assertOk();
    expect($notebook->refresh()->watch_enabled)->toBeFalse()->and(WatchItem::onBoard()->count())->toBe(0);
});

it('escapes what a page and a person wrote', function () {
    $item = WatchItem::factory()->create(['title' => '<img src=x onerror=1>', 'evidence' => '<script>1</script>']);
    app(WatchBoard::class)->comment($item, '<b>oi</b>', $this->editor);

    $content = $this->actingAs($this->editor)->getJson(route('watch.show', $item))->json('content');
    expect($content)->not->toContain('<script>1')->not->toContain('<img src=x')->not->toContain('<b>oi');
});
