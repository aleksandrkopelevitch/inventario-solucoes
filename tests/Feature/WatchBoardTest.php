<?php

use App\Enums\PersonSolutionRole;
use App\Enums\WatchColumn;
use App\Enums\WatchDismissal;
use App\Enums\WatchKind;
use App\Enums\WatchPageState;
use App\Models\Person;
use App\Models\Solution;
use App\Models\WatchItem;
use App\Models\WatchPageScan;
use App\Services\Watch\WatchBoard;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

/*
 * What a reading does to the board, and what people do to it.
 * Spec: docs-and-specs/proactive-watch.md §4.5 and §8.1.
 *
 * Two failures matter more than the rest: a task that disappears and a card that
 * comes back twice.
 */

beforeEach(fn () => $this->travelTo('2026-12-07 12:00:00'));

function watchTable(string ...$rows): string
{
    return "## Tarefas\n\n| # | Tarefa | Responsável | Status | Prazo |\n|---|---|---|---|---|\n" . implode("\n", $rows);
}

it('puts each item in the column the page points to', function (string $row, array $item, WatchColumn $column) {
    Person::factory()->create(['name' => 'Elaine Cristina']);
    watchRead(watchPage(watchTable($row)), watchItem($item));

    expect(WatchItem::sole()->board_column)->toBe($column);
})->with([
    'under way'            => ['| 1 | Atualizar o SIAC | Elaine Cristina | Em andamento | 18/12/2026 |', ['status' => 'Em andamento', 'due' => '18/12/2026'], WatchColumn::InProgress],
    'waiting'              => ['| 1 | Receber o contrato | Jurídico | Aguardando fornecedor | |', ['status' => 'Aguardando fornecedor'], WatchColumn::Waiting],
    'near date'            => ['| 1 | Atualizar o SIAC | | Pendente | 18/12/2026 |', ['status' => 'Pendente', 'due' => '18/12/2026'], WatchColumn::ToDo],
    'far date'             => ['| 1 | Atualizar o SIAC | | Pendente | 18/03/2027 |', ['status' => 'Pendente', 'due' => '18/03/2027'], WatchColumn::Scheduled],
    'expires in 59 days'   => ['| 1 | Token da Devpartner | | Pendente | 04/02/2027 |', ['kind' => 'expiration', 'due' => '04/02/2027'], WatchColumn::ToDo],
    'expires in 61 days'   => ['| 1 | Token da Devpartner | | Pendente | 06/02/2027 |', ['kind' => 'expiration', 'due' => '06/02/2027'], WatchColumn::Scheduled],
    'somebody named'       => ['| 1 | Atualizar o SIAC | Elaine Cristina | Pendente | |', ['owner' => 'Elaine Cristina'], WatchColumn::ToDo],
    'nobody and no date'   => ['| 1 | Atualizar o SIAC | | Pendente | |', [], WatchColumn::Triage],
    'question with a date' => ['| 1 | Definir o plano | | Pendente | 18/12/2026 |', ['statement' => 'open_question', 'due' => '18/12/2026'], WatchColumn::Triage],
]);

it('takes the owners the page states, and leaves the ones a person set', function () {
    [$elaine, $juciane] = [Person::factory()->create(['name' => 'Elaine Cristina']), Person::factory()->create(['name' => 'Juciane Silva'])];
    $page = watchPage(watchTable('| 1 | Atualizar o SIAC | Elaine Cristina | Pendente | |'));
    watchRead($page, watchItem(['owner' => 'Elaine Cristina']));

    $card = WatchItem::sole();
    expect($card->owners->modelKeys())->toBe([$elaine->id]);

    app(WatchBoard::class)->assign($card, [$juciane->id], admin());
    watchRead($page, watchItem(['owner' => 'Elaine Cristina']));

    expect($card->fresh()->owners->modelKeys())->toBe([$juciane->id]);
});

it('knows a card again under another title, another order and another status', function () {
    $page = watchPage(watchTable('| 1 | Atualizar o SIAC em produção | | Pendente | |', '| 2 | Confirmar o link de pagamento | | Pendente | |'));
    watchRead($page, watchItem(['title' => 'Atualizar o SIAC', 'evidence' => [1]]), watchItem(['title' => 'Confirmar o link', 'evidence' => [2]]));
    [$siac, $link] = WatchItem::orderBy('id')->get();
    app(WatchBoard::class)->move([$siac], WatchColumn::Waiting, admin());

    $page->update(['documentation' => watchTable('| 1 | Confirmar o link de pagamento | | Pendente | |', '| 2 | Atualizar o SIAC em produção | Infra | Em análise | 20/12/2026 |')]);
    $created = watchRead($page, watchItem(['title' => 'Validar link', 'evidence' => [1]]), watchItem(['title' => 'Subir a versão nova do SIAC', 'evidence' => [2], 'status' => 'Em análise', 'due' => '20/12/2026']));

    expect($created)->toBe(0)->and(WatchItem::count())->toBe(2)
        ->and($siac->refresh())->title->toBe('Atualizar o SIAC')->board_column->toBe(WatchColumn::Waiting)->source_status->toBe('Em análise')
        ->and($siac->dueLabel())->toBe('20/12/2026')
        ->and($link->refresh()->title)->toBe('Confirmar o link');
});

it('trusts the text over a model that forgot an item or split it', function () {
    $page = watchPage("Pendente: confirmar o prazo da migração.\n\nPendente: revisar o contrato de suporte.");
    watchRead($page, watchItem(['title' => 'Prazo', 'evidence' => [1]]), watchItem(['title' => 'Contrato', 'evidence' => [2, 1]]));

    $page->update(['documentation' => $page->documentation . "\n\nUma linha nova, sem tarefa."]);
    $created = watchRead($page, watchItem(['title' => 'Prazo de outro jeito', 'evidence' => [1]]));

    expect($created)->toBe(0)
        ->and(WatchItem::pluck('page_state')->unique()->all())->toBe([WatchPageState::InSync])
        ->and(WatchItem::open()->count())->toBe(2);
});

it('concludes a card when the page does, whether or not the model says so', function (string $before, string $after, array $reply, array $cited = [1]) {
    $page = watchPage($before);
    watchRead($page, watchItem(['evidence' => $cited]));
    $page->update(['documentation' => $after]);
    watchRead($page, ...$reply);

    expect(WatchItem::sole())->board_column->toBe(WatchColumn::Done)->completed_at->not->toBeNull()->page_state->toBe(WatchPageState::InSync)
        ->and(WatchItem::sole()->events->first()->text)->toBe('Concluído na documentação');
})->with([
    'row, by the model'    => fn () => [watchTable('| 1 | Atualizar o SIAC | | Pendente | |'), watchTable('| 1 | Atualizar o SIAC | | ✅ Concluído | |'), [watchItem(['status' => '✅ Concluído'])]],
    'row, by the text'     => fn () => [watchTable('| 1 | Atualizar o SIAC | | Pendente | |'), watchTable('| 1 | Atualizar o SIAC | | ✅ Concluído | |'), []],
    'ticked, by the model' => fn () => ["Pendências:\n\n- [ ] Entregar a API Key", "Pendências:\n\n- [x] Entregar a API Key", [watchItem(['evidence' => [2]])], [1, 2]],
    'ticked, by the text'  => fn () => ['- [ ] Entregar a API Key pendente', '- [x] Entregar a API Key pendente', []],
]);

it('says so when the text is gone, once, and never drops the card', function () {
    $page = watchPage("Pendente: revisar o contrato de suporte.\n\nPendente: confirmar o prazo.");
    watchRead($page, watchItem(['evidence' => [1]]), watchItem(['evidence' => [2]]));

    $page->update(['documentation' => 'Pendente: confirmar o prazo.']);
    watchRead($page, watchItem());
    $page->update(['documentation' => 'Pendente: confirmar o prazo. Outra frase.']);
    watchRead($page, watchItem());

    $gone = WatchItem::orderBy('id')->first();
    expect($gone)->page_state->toBe(WatchPageState::Vanished)->completed_at->toBeNull()
        ->and($gone->events()->where('type', 'page')->count())->toBe(1);

    $page->update(['documentation' => '']);
    $this->artisan('watch:scan')->assertSuccessful();
    expect(WatchItem::where('page_state', WatchPageState::Vanished)->count())->toBe(2);
});

it('follows a reworded line when there is only one way to read it', function () {
    $page = watchPage("## Pendências\n\nPendente: revisar o contrato de suporte.");
    watchRead($page, watchItem());

    $page->update(['documentation' => "## Pendências\n\nFalta o jurídico validar a minuta, ainda pendente."]);
    expect(watchRead($page, watchItem(['title' => 'Validar minuta'])))->toBe(0)
        ->and(WatchItem::sole()->evidence)->toContain('minuta');
});

it('keeps a dismissed item dismissed, and still shows a new one beside it', function () {
    $page = watchPage("Pendências do projeto:\n\nPendente: revisar o contrato de suporte.");
    watchRead($page, watchItem(['evidence' => [1, 2]]));
    app(WatchBoard::class)->dismiss([WatchItem::sole()], WatchDismissal::NotATask, null, admin());

    $page->update(['documentation' => $page->documentation . "\n\nPendente: renovar o certificado."]);
    $created = watchRead($page, watchItem(['title' => 'Contrato', 'evidence' => [2]]), watchItem(['title' => 'Certificado', 'evidence' => [3, 1]]));

    expect($created)->toBe(1)->and(WatchItem::open()->sole()->title)->toBe('Certificado');
});

it('shows a new task of a list whose introduction every item cites', function () {
    $page = watchPage("Pendências:\n\n- Entregar a API Key\n- Liberar o IP");
    watchRead($page, watchItem(['title' => 'API Key', 'evidence' => [1, 2]]), watchItem(['title' => 'IP', 'evidence' => [1, 3]]));
    expect(WatchItem::count())->toBe(2);

    $page->update(['documentation' => $page->documentation . "\n- Renovar o certificado"]);
    $created = watchRead($page,
        watchItem(['title' => 'Liberar IP', 'evidence' => [1, 3]]),
        watchItem(['title' => 'Certificado', 'evidence' => [1, 4]]),
        watchItem(['title' => 'Chave', 'evidence' => [1, 2]]),
    );

    expect($created)->toBe(1)->and(WatchItem::latest('id')->first()->title)->toBe('Certificado')
        ->and(WatchItem::where('page_state', WatchPageState::InSync)->count())->toBe(3);
});

it('opens the next cycle when the page registers a renewal', function () {
    $owner = Person::factory()->create();
    $page = watchPage('O token da Devpartner é válido até 01/12/2026.');
    watchRead($page, watchItem(['kind' => 'expiration', 'title' => 'Renovar o token', 'due' => '01/12/2026']));
    $old = WatchItem::sole();
    app(WatchBoard::class)->assign($old, [$owner->id], admin());

    $page->update(['documentation' => 'O token da Devpartner é válido até 01/12/2027.']);
    watchRead($page, watchItem(['kind' => 'expiration', 'title' => 'Outro título', 'due' => '01/12/2027']));
    watchRead($page, watchItem(['kind' => 'expiration', 'title' => 'Mais um título', 'due' => '01/12/2027']));

    $next = WatchItem::open()->sole();
    expect(WatchItem::count())->toBe(2)
        ->and($old->refresh()->board_column)->toBe(WatchColumn::Done)
        ->and($next)->previous_item_id->toBe($old->id)->title->toBe('Renovar o token')->board_column->toBe(WatchColumn::Scheduled)
        ->and($next->dueLabel())->toBe('01/12/2027')
        ->and($next->owners->modelKeys())->toBe([$owner->id]);
});

it('brings a routine back when it is concluded, and the page does not undo that', function () {
    $page = watchPage('A cada 3 meses, trocar as credenciais. Feito pela última vez em 10/10/2026.');
    $item = watchItem(['kind' => 'recurring', 'title' => 'Trocar credenciais', 'evidence' => [1, 2], 'period' => 'A cada 3 meses', 'last_done' => '10/10/2026']);
    watchRead($page, $item);

    $first = WatchItem::sole();
    expect($first->dueLabel())->toBe('10/01/2027');

    app(WatchBoard::class)->move([$first], WatchColumn::Done, admin());
    watchRead($page, $item);

    expect(WatchItem::count())->toBe(2)->and(WatchItem::open()->sole()->dueLabel())->toBe('10/04/2027');
});

it('flags a concluded card whose page still asks for it, until the page agrees', function () {
    $page = watchPage(watchTable('| 1 | Atualizar o SIAC | | Pendente | |'));
    watchRead($page, watchItem());
    app(WatchBoard::class)->move([WatchItem::sole()], WatchColumn::Done, admin());
    expect(WatchItem::sole()->page_state)->toBe(WatchPageState::StillOpen);

    $page->update(['documentation' => watchTable('| 1 | Atualizar o SIAC | | Concluído | |')]);
    watchRead($page, watchItem(['status' => 'Concluído']));
    expect(WatchItem::sole())->page_state->toBe(WatchPageState::InSync)->board_column->toBe(WatchColumn::Done);
});

it('closes a joined card only when both pages do', function () {
    [$one, $two] = [watchPage(watchTable('| 1 | Atualizar o SIAC | | Pendente | |')), watchPage(watchTable('| 1 | Subir a versão do SIAC | | Pendente | |'))];
    watchRead($one, watchItem());
    watchRead($two, watchItem());
    [$card, $twin] = WatchItem::orderBy('id')->get();
    app(WatchBoard::class)->join($card, $twin, admin());

    expect(WatchItem::onBoard()->pluck('id')->all())->toBe([$card->id]);

    $one->update(['documentation' => watchTable('| 1 | Atualizar o SIAC | | Concluído | |')]);
    watchRead($one, watchItem(['status' => 'Concluído']));
    expect($card->refresh())->completed_at->toBeNull()->page_state->toBe(WatchPageState::Closed);

    $two->update(['documentation' => watchTable('| 1 | Subir a versão do SIAC | | Concluído | |')]);
    watchRead($two, watchItem(['status' => 'Concluído']));
    expect($card->refresh()->board_column)->toBe(WatchColumn::Done);
});

it('sets old items apart by the calendar, unless a person says they still count', function () {
    $page = watchPage('Reunião de 10/09/2026. Pendente: revisar o contrato.');
    watchRead($page, watchItem(['evidence' => [2]]));
    expect(WatchItem::onBoard()->count())->toBe(1);

    // Nobody edits the page; only time passes.
    $this->travelTo('2027-02-01 12:00:00');
    expect(WatchItem::onBoard()->count())->toBe(0)->and(WatchItem::stale()->count())->toBe(1);

    app(WatchBoard::class)->keep(WatchItem::all(), admin());
    expect(WatchItem::onBoard()->count())->toBe(1)->and(WatchItem::stale()->count())->toBe(0);
});

it('keeps items with no date and no dated page on the board', function () {
    watchRead(watchPage('Pendente: revisar o contrato.'), watchItem());

    expect(WatchItem::onBoard()->count())->toBe(1);
});

it('raises one card per page with a credential in clear text, without the value', function () {
    $key = watchCredential();
    $page = watchPage("## Acesso\n\nToken: {$key}");
    watchRead($page);
    $card = WatchItem::sole();

    expect($card->kind)->toBe(WatchKind::ExposedCredential)->and(json_encode($card->getAttributes()))->not->toContain($key);

    app(WatchBoard::class)->dismiss([$card], WatchDismissal::NotATask, null, admin());
    watchRead($page);
    expect(WatchItem::count())->toBe(1);

    app(WatchBoard::class)->restore($card, admin());
    $page->update(['documentation' => "## Acesso\n\nToken: {% secret %}{$key}{% endsecret %}"]);
    watchRead($page);
    expect($card->refresh()->board_column)->toBe(WatchColumn::Done);
});

it('leaves the cards alone when the model fails, and reads the page again next time', function () {
    $page = watchPage('Pendente: revisar o contrato.');
    watchRead($page, watchItem());

    $page->update(['documentation' => 'Pendente: outra coisa, bem diferente.']);
    fakeWatchModel(new RuntimeException('fora do ar'));
    $this->artisan('watch:scan');
    expect(WatchItem::sole()->page_state)->toBe(WatchPageState::InSync)->and(WatchPageScan::sole())->content_hash->toBeNull()->error->toContain('fora do ar');

    $model = fakeWatchModel(watchReply(watchItem()));
    $this->artisan('watch:scan')->assertSuccessful();
    expect($model->prompts)->toHaveCount(1);
});

it('reads a page again only when it changed', function () {
    $page = watchPage('Pendente: revisar o contrato.');
    $model = fakeWatchModel(watchReply(watchItem()));

    $this->artisan('watch:scan')->assertSuccessful();
    cache()->flush();
    $this->artisan('watch:scan')->assertSuccessful();
    expect($model->prompts)->toHaveCount(1)->and(WatchItem::count())->toBe(1);

    $page->update(['documentation' => 'Pendente: revisar o contrato. E o anexo, pendente.']);
    $this->artisan('watch:scan')->assertSuccessful();
    expect($model->prompts)->toHaveCount(2);
});

it('hides the items of a caderno that was switched off, and brings them back', function () {
    $page = watchPage('Pendente: revisar o contrato.');
    watchRead($page, watchItem());

    $page->notebook->forceFill(['watch_enabled' => false])->save();
    expect(WatchItem::onBoard()->count())->toBe(0);

    $page->notebook->forceFill(['watch_enabled' => true])->save();
    expect(WatchItem::onBoard()->count())->toBe(1);
});

it('moves what is scheduled to "A fazer" when it is time', function () {
    $item = WatchItem::factory()->in(WatchColumn::Scheduled)->create(['kind' => WatchKind::Expiration, 'due_at' => '2027-02-10 12:00:00', 'due_precision' => 'day']);

    expect(app(WatchBoard::class)->startDue())->toBe(0);
    $this->travelTo('2026-12-13 12:00:00');
    expect(app(WatchBoard::class)->startDue())->toBe(1)->and($item->refresh()->board_column)->toBe(WatchColumn::ToDo);
});

it('keeps one card for the solutions nobody answers for', function () {
    watchPage('Nada a fazer aqui.');
    fakeWatchModel();
    $solutions = Solution::factory()->count(2)->create(['status' => 'active']);

    $this->artisan('watch:scan')->assertSuccessful();
    expect(WatchItem::sole()->title)->toBe('2 soluções ativas sem responsável');

    $solutions->each(fn (Solution $solution) => $solution->people()->attach(Person::factory()->create(), ['role' => PersonSolutionRole::Technical->value]));
    $this->artisan('watch:scan')->assertSuccessful();
    expect(WatchItem::sole()->board_column)->toBe(WatchColumn::Done);
});
