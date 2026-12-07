<?php

use App\Actions\Watch\ScanPage;
use App\Enums\AccessModule;
use App\Enums\WatchDismissal;
use App\Enums\WatchKind;
use App\Enums\WatchPageState;
use App\Enums\WatchRuleScope;
use App\Models\DocumentationPage;
use App\Models\Notebook;
use App\Models\User;
use App\Models\WatchItem;
use App\Models\WatchRule;
use App\Services\Watch\RuleDrafter;
use App\Services\Watch\WatchBoard;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\Usage;

uses(LazilyRefreshDatabase::class);

/*
 * "Ensinar o iSol". Spec: docs-and-specs/proactive-watch.md §4.6. The fear is a rule
 * that hides real work, so most of this is about what a rule may NOT do.
 */

beforeEach(function () {
    $this->editor = User::factory()->editor(AccessModule::Documentation)->create();
});

function watchRule(WatchItem|DocumentationPage $on, array $with = []): WatchRule
{
    $page = $on instanceof WatchItem ? $on->page : $on;

    return WatchRule::query()->create([...[
        'text'        => 'Status de chamado do fornecedor não é tarefa.', 'kind' => WatchKind::Task, 'scope' => WatchRuleScope::Notebook,
        'notebook_id' => $page->notebook_id, 'documentation_page_id' => $page->id, 'example' => 'Chamado 12: pendente',
    ], ...$with]);
}

function fakeRuleModel(string|Throwable $reply): RuleDrafter
{
    $fake = new class($reply) extends RuleDrafter
    {
        public string $asked = '';

        public function __construct(private string|Throwable $reply) {}

        protected function prompt(string $instructions, string $prompt): AgentResponse
        {
            $this->asked = $prompt;

            return $this->reply instanceof Throwable ? throw $this->reply : new AgentResponse('fake', $this->reply, new Usage(1, 1), new Meta('gemini', 'fake'));
        }
    };

    app()->instance(RuleDrafter::class, $fake);

    return $fake;
}

it('is taught in two steps: the rule and its effect, then what the person kept of both', function () {
    $notebook = Notebook::factory()->create();
    $page = fn () => DocumentationPage::factory()->for($notebook);
    $item = WatchItem::factory()->for($page(), 'page')->create(['title' => 'Chamado 12']);
    [$goes, $stays, $unrelated] = WatchItem::factory()->count(3)->for($page(), 'page')->create();
    $elsewhere = WatchItem::factory()->create();
    $confirmed = WatchItem::factory()->for($page(), 'page')->create();
    app(WatchBoard::class)->confirm($confirmed, $this->editor);

    $this->actingAs($this->editor)->postJson(route('watch.dismiss', $item), ['reason' => 'not_a_task'])->assertOk()->assertSee('Ensinar o iSol');

    $key = watchCredential();
    $model = fakeRuleModel('{"rule": "Status de chamado do fornecedor não é tarefa.", "matches": [1, 2, 99]}');
    $this->postJson(route('watch.rules.draft', $item), ['why' => "é status de chamado, senha: {$key}", 'scope' => 'notebook'])->assertOk()
        ->assertSee('estes 2 itens')->assertSee($goes->title)->assertSee($stays->title)->assertDontSee($unrelated->title);

    expect($model->asked)->toContain($unrelated->title)->not->toContain($elsewhere->title)->not->toContain($confirmed->title)->not->toContain($key)
        ->and(WatchRule::count())->toBe(0)->and($goes->refresh()->dismissed_at)->toBeNull();

    $this->postJson(route('watch.rules.store', $item), [
        'text'  => 'Status de chamado de fornecedor não é tarefa nossa.',
        'scope' => 'notebook',
        'shown' => [$goes->id, $stays->id],
        'items' => [$goes->id, $elsewhere->id, $confirmed->id],
    ])->assertOk();

    $rule = WatchRule::sole();
    expect($rule)->text->toBe('Status de chamado de fornecedor não é tarefa nossa.')->created_by_id->toBe($this->editor->id)
        ->counter_examples->toBe([$stays->evidence])
        ->and($rule->held->modelKeys())->toBe([$goes->id])
        ->and($stays->refresh()->confirmed_at)->not->toBeNull()
        ->and($elsewhere->refresh()->dismissed_at)->toBeNull()
        ->and($confirmed->refresh()->dismissed_at)->toBeNull();
});

it('learns only from "Não é tarefa", and for all the documentation only from an admin', function () {
    fakeRuleModel('{"rule": "Uma regra qualquer.", "matches": []}');
    $item = WatchItem::factory()->create();
    $ask = fn (string $scope) => $this->postJson(route('watch.rules.draft', $item), ['why' => 'porque não é tarefa', 'scope' => $scope]);
    $board = app(WatchBoard::class);

    $this->actingAs($this->editor);
    $ask('page')->assertStatus(422);
    $board->dismiss([$item], WatchDismissal::Solved, null, $this->editor);
    $ask('page')->assertStatus(422);
    $this->getJson(route('watch.show', $item))->assertDontSee('Ensinar o iSol');

    $board->dismiss([$item], WatchDismissal::NotATask, null, $this->editor);
    $ask('page')->assertOk();
    $ask('all')->assertStatus(422);
    $this->postJson(route('watch.rules.store', $item), ['text' => 'Uma regra qualquer.', 'scope' => 'all'])->assertStatus(422);
    $this->actingAs(admin());
    $ask('all')->assertOk();

    $this->actingAs(User::factory()->create());
    $ask('page')->assertForbidden();
    $this->deleteJson(route('watch.rules.destroy', watchRule($item)))->assertForbidden();
});

it('says so when the model gives no rule', function (string|Throwable $reply) {
    fakeRuleModel($reply);
    $item = WatchItem::factory()->create();
    app(WatchBoard::class)->dismiss([$item], WatchDismissal::NotATask, null, $this->editor);

    $this->actingAs($this->editor)->postJson(route('watch.rules.draft', $item), ['why' => 'porque não é tarefa', 'scope' => 'page'])
        ->assertStatus(422)->assertJsonPath('type', 'warning');
})->with(['prose' => 'Não sei.', 'empty' => '{"rule": ""}', 'timeout' => fn () => new ConnectionException('timeout')]);

it('keeps a new item off the board, and shows it under the rule', function () {
    $page = watchPage("## Pendências\n\n- Chamado 34 pendente com o fornecedor\n- Revisar o contrato pendente\n");
    $rule = watchRule($page);
    $lines = fn (int $n, array $with = []) => watchItem(['title' => 'Item ' . 'ABCD'[$n - 1], 'evidence' => [$n], ...$with]);

    expect(watchRead($page, $lines(1, ['rule' => $rule->id]), $lines(2)))->toBe(1)
        ->and(WatchItem::onBoard()->pluck('title')->all())->toBe(['Item B'])
        ->and($rule->held()->pluck('title')->all())->toBe(['Item A']);

    // Read again, it is the same card and not another one.
    watchRead($page, $lines(1, ['rule' => $rule->id]), $lines(2));
    watchRead($page, $lines(1), $lines(2));
    expect(WatchItem::count())->toBe(2)->and(WatchItem::onBoard()->count())->toBe(1);
    $this->actingAs($this->editor)->get(route('watch.rules'))->assertOk()->assertSee($rule->text)->assertSee('1 item fora do painel');
});

it('hides nothing with a rule that does not reach it', function (Closure $rule) {
    $page = watchPage("## Pendências\n\n- Chamado 34 pendente com o fornecedor\n");

    expect(watchRead($page, watchItem(['rule' => $rule($page)])))->toBe(1)->and(WatchItem::onBoard()->count())->toBe(1);
})->with([
    'unknown'         => [fn () => 999],
    'another caderno' => [fn () => watchRule(DocumentationPage::factory()->create())->id],
    'another page'    => [fn ($page) => watchRule(DocumentationPage::factory()->for($page->notebook)->create(), ['scope' => 'page'])->id],
    'another kind'    => [fn ($page) => watchRule($page, ['kind' => 'expiration'])->id],
    'switched off'    => [fn ($page) => tap(watchRule($page), fn ($rule) => $rule->forceFill(['disabled_at' => now()])->save())->id],
]);

it('does not take away a card that is already on the board', function () {
    $page = watchPage("## Pendências\n\n- Chamado 34 pendente com o fornecedor\n");
    watchRead($page, watchItem());
    watchRead($page, watchItem(['rule' => watchRule($page)->id]));

    expect(WatchItem::onBoard()->sole()->page_state)->toBe(WatchPageState::InSync);
});

it('tells the model only the rules that reach the page, and leaves the other prompts alone', function () {
    $page = watchPage("## Pendências\n\n- Chamado 34 pendente com o fornecedor\n");
    $model = fakeWatchModel();
    app(ScanPage::class)->handle($page->fresh(), fresh: true);

    watchRule(DocumentationPage::factory()->create(), ['text' => 'De outro caderno.']);
    app(ScanPage::class)->handle($page->fresh(), fresh: true);
    expect($model->prompts[1])->toBe($model->prompts[0]);

    $rule = watchRule($page, ['counter_examples' => ['Cobrar o fornecedor do chamado 9']]);
    app(ScanPage::class)->handle($page->fresh(), fresh: true);
    expect($model->prompts[2])->toContain("- {$rule->id} (task): {$rule->text}")->toContain('Não vale para: "Cobrar o fornecedor do chamado 9"');
});

it('gives back what it held: one item as an exception, or all of them when switched off', function () {
    $item = WatchItem::factory()->create();
    $rule = watchRule($item);
    [$task, $other, $gone] = WatchItem::factory()->count(3)->for($item->page, 'page')->create();
    foreach ([$task, $other, $gone] as $held) {
        app(WatchBoard::class)->hold($held, $rule);
    }
    $gone->forceFill(['page_state' => WatchPageState::Vanished])->save();

    $this->actingAs($this->editor)->postJson(route('watch.restore', $task))->assertOk();
    expect($task->refresh()->isOpen())->toBeTrue()->and($rule->refresh()->counter_examples)->toBe([$task->evidence]);

    $this->deleteJson(route('watch.rules.destroy', $rule))->assertOk()->assertJsonPath('message', 'Regra desligada. 1 item voltou ao painel.');
    expect($other->refresh())->isOpen()->toBeTrue()->kept_at->toBeNull()
        ->and($gone->refresh()->isOpen())->toBeFalse()
        ->and($rule->refresh()->disabled_at)->not->toBeNull();
});

it('compares a new reading with the board and changes nothing', function () {
    Storage::fake('local');
    $page = watchPage("## Pendências\n\n- Revisar o contrato pendente\n- Chamado 34 pendente\n- Trocar o servidor, pendente\n- Definir o prazo pendente\n");
    $n = fn (int $line) => watchItem(['title' => 'Item ' . 'ABCD'[$line - 1], 'evidence' => [$line]]);
    watchRead($page, $n(1), $n(2), $n(3));
    app(WatchBoard::class)->dismiss([WatchItem::firstWhere('title', 'Item B')], WatchDismissal::NotATask, null, $this->editor);
    $before = WatchItem::query()->orderBy('id')->get()->toArray();

    // Finds the first, not the third, brings the dismissed one back and one nobody had.
    fakeWatchModel(watchReply($n(1), $n(2), $n(4)));
    $this->artisan('watch:evaluate')->assertSuccessful();

    $report = Storage::disk('local')->get(Storage::disk('local')->files('watch')[0]);
    expect($report)->toContain('| Itens que deveriam ser encontrados | 2 |')
        ->toMatch('/## Não encontrados desta vez\n\n- [^\n]+\*\*Item C\*\*/')
        ->toMatch('/que voltaram\n\n- [^\n]+\*\*Item B\*\*/')
        ->toMatch('/painel não tem\n\n- [^\n]+\*\*Item D\*\*/')
        ->and(WatchItem::query()->orderBy('id')->get()->toArray())->toBe($before);
});
