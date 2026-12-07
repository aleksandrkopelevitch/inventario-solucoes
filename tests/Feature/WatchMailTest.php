<?php

use App\Actions\Watch\SendWatchDigest;
use App\Enums\WatchColumn;
use App\Enums\WatchKind;
use App\Enums\WatchPageState;
use App\Mail\WatchDigestMail;
use App\Models\DocumentationPage;
use App\Models\Person;
use App\Models\WatchItem;
use App\Models\WatchMail;
use App\Services\Watch\WatchBoard;
use App\Support\Watch\Digest;
use App\Support\Watch\MailQuote;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(LazilyRefreshDatabase::class);

/*
 * The mails of the proactive watch. Spec: docs-and-specs/proactive-watch.md §7.
 * Each thing is said once, and a Monday always has a mail.
 */

beforeEach(function () {
    Mail::fake();
    config(['watch.mail_to' => ['uma@example.com']]);
    $this->travelTo('2026-12-08 11:00:00'); // a Tuesday
});

/** Weeks already had their summary: what comes next is a daily mail. */
function watchSummarySent(): void
{
    WatchMail::query()->create(['weekly' => true, 'subject' => 'x', 'numbers' => ['open' => 5], 'sent_at' => now()->subDay()]);
}

function watchDue(string $date, array $with = []): WatchItem
{
    return WatchItem::factory()->in(WatchColumn::ToDo)->create([...['created_at' => now()->subWeek(), 'due_at' => "{$date} 12:00:00", 'due_precision' => 'day'], ...$with]);
}

function watchSend(bool $weekly = false): ?Digest
{
    return app(SendWatchDigest::class)->handle($weekly);
}

/** @return list<string> */
function watchTitles(Digest $digest, string $section): array
{
    return array_column(collect($digest->sections)->firstWhere('title', $section)['lines'] ?? [], 'title');
}

it('starts with a summary: the backlog as numbers, not as news', function () {
    WatchItem::factory()->count(30)->create();

    $digest = watchSend();

    expect($digest)->weekly->toBeTrue()->subject->toBe('[iSol] Resumo da semana: 30 em aberto')
        ->and(watchTitles($digest, 'Novos desde o último e-mail'))->toBe([])
        ->and(watchTitles($digest, 'Itens sem responsável'))->toHaveCount(10)
        ->and($digest->numbers['ownerless'])->count->toBe(30);
    Mail::assertQueued(WatchDigestMail::class, fn ($mail) => $mail->hasTo('uma@example.com'));

    expect(watchSend())->toBeNull();
    Mail::assertQueuedCount(1);
});

it('sends the summary every week with nothing due, compared with the last one', function () {
    watchSummarySent();
    expect(watchSend())->toBeNull();

    $this->travelTo('2026-12-14 11:00:00');
    expect(watchSend())->weekly->toBeTrue()->and(WatchMail::count())->toBe(2)
        ->and(watchSend(weekly: true)->numbers['open'])->toMatchArray(['count' => 0, 'before' => 0]);
});

it('sends on Tuesday the summary a Monday missed', function () {
    WatchMail::query()->create(['weekly' => true, 'subject' => 'x', 'numbers' => [], 'sent_at' => '2026-12-01 11:00:00']);

    expect(watchSend()->weekly)->toBeTrue();
});

it('warns once at each threshold, and weekly once it is overdue', function () {
    watchSummarySent();
    $item = watchDue('2026-12-18', ['title' => 'Atualizar o SIAC']);
    $sent = [];

    foreach (range(0, 25) as $day) {
        $this->travelTo('2026-12-08 11:00:00');
        $this->travel($day)->days();

        // Daily mails only: the summaries repeat the dates by design.
        WatchMail::query()->create(['weekly' => true, 'subject' => 'x', 'numbers' => [], 'sent_at' => now()]);

        if ($digest = watchSend()) {
            $sent[now()->format('d/m')] = $digest->subject;
        }
    }

    expect($sent)->toBe([
        '08/12' => '[iSol] Atualizar o SIAC vence em 10 dias',
        '11/12' => '[iSol] Atualizar o SIAC vence em 7 dias',
        '17/12' => '[iSol] Atualizar o SIAC vence amanhã',
        '18/12' => '[iSol] Atualizar o SIAC vence hoje',
        '25/12' => '[iSol] Atualizar o SIAC venceu há 7 dias',
        '01/01' => '[iSol] Atualizar o SIAC venceu há 14 dias',
    ])->and($item->refresh()->last_alert)->toBe('2026-12-18:w2');
});

it('starts over when the date changes', function () {
    watchSummarySent();
    $item = watchDue('2026-12-10');
    watchSend();
    expect(watchSend())->toBeNull();

    $item->update(['due_at' => '2026-12-11 12:00:00']);
    expect(watchSend())->not->toBeNull();
});

it('warns 60 days before an expiration and not before', function () {
    watchSummarySent();
    watchDue('2027-02-07', ['kind' => WatchKind::Expiration]);

    expect(watchSend())->toBeNull();
    $this->travel(1)->days();
    expect(watchSend()->subject)->toContain('vence em 60 dias');
});

it('gives no deadline warning about a question nobody touched, a closed item or a text that is gone', function () {
    watchSummarySent();
    $question = watchDue('2026-12-10', ['statement' => 'open_question']);
    watchDue('2026-12-10')->forceFill(['page_state' => WatchPageState::Vanished])->save();
    watchDue('2026-12-10')->forceFill(['completed_at' => now()])->save();
    watchDue('2026-12-10')->forceFill(['dismissed_at' => now()])->save();

    expect(watchSend())->toBeNull();

    app(WatchBoard::class)->confirm($question, admin());
    expect(watchSend()->alerts)->toHaveCount(1);
});

it('announces what iSol found since the last mail, the questions of a page as one line', function () {
    watchSummarySent();
    WatchItem::factory()->create(['title' => 'Revisar o contrato']);
    WatchItem::factory()->count(3)->question()->for(DocumentationPage::factory()->create(), 'page')->create();
    WatchItem::factory()->manual()->create(['title' => 'Digitado por alguém']);
    WatchItem::factory()->create(['title' => 'Antigo', 'created_at' => now()->subWeek()]);

    expect(watchTitles(watchSend(), 'Novos itens'))->toBe(['Revisar o contrato', '3 perguntas em aberto']);

    $this->travel(1)->days();
    expect(watchSend())->toBeNull();
});

it('puts a credential in clear text first', function () {
    watchSummarySent();
    watchDue('2026-12-10');
    WatchItem::factory()->for(DocumentationPage::factory()->create(['title' => 'Acessos']), 'page')->create(['kind' => WatchKind::ExposedCredential, 'origin' => 'computed']);

    expect(watchSend())->subject->toBe('[iSol] Credencial em texto aberto: Acessos, e mais 1 item')
        ->sections->{0}->title->toBe('Credencial em texto aberto');
});

it('leaves for tomorrow the warnings that did not fit', function () {
    watchSummarySent();
    foreach (range(1, 13) as $i) {
        watchDue('2026-12-10');
    }

    expect(watchSend()->alerts)->toHaveCount(10)->and(watchSend()->alerts)->toHaveCount(3)->and(watchSend())->toBeNull();
});

it('says each item once in the summary', function () {
    watchDue('2026-12-18', ['title' => 'Com data']);
    WatchItem::factory()->create(['title' => 'Sem data']);

    $digest = watchSend();
    expect(watchTitles($digest, 'Vencidos e próximos 90 dias'))->toBe(['Com data'])
        ->and(watchTitles($digest, 'Outros itens sem responsável'))->toBe(['Sem data']);
});

it('lists what stopped', function () {
    $owner = Person::factory()->create();
    $stopped = WatchItem::factory()->in(WatchColumn::InProgress)->create(['title' => 'Parado']);
    $stopped->events()->create(['type' => 'detected', 'text' => 'x'])->forceFill(['created_at' => now()->subDays(40)])->save();
    $stopped->owners()->attach($owner);
    $moving = WatchItem::factory()->in(WatchColumn::InProgress)->create(['title' => 'Andando']);
    app(WatchBoard::class)->comment($moving, 'Quase lá', admin());

    expect(watchTitles(watchSend(), 'Parados há mais de 30 dias'))->toBe(['Parado']);
});

it('writes a mail with the owner, the quote, what to do and links, and nothing executable', function () {
    watchSummarySent();
    $item = watchDue('2026-12-10', [
        'title'        => 'Renovar <b>token</b>',
        'kind'         => WatchKind::Expiration,
        'evidence'     => 'Sistema: RD | Senha: abc123 | Validade: 10/12/2026',
        'instructions' => ['Abrir chamado na <script>x</script>'],
    ]);
    app(WatchBoard::class)->assign($item, [Person::factory()->create(['name' => 'Elaine Cristina'])->id], admin());

    $mail = new WatchDigestMail(unserialize(serialize(watchSend())));
    $html = $mail->render();

    expect($html)->toContain('Elaine Cristina')->toContain('10/12/2026 · em 2 dias')->toContain('Abrir chamado')->toContain(route('watch.show', $item))
        ->not->toContain('abc123')->not->toContain('<script>')->not->toContain('<b>token');
    $mail->assertSeeInText('Renovar <b>token</b> | 10/12/2026');
});

it('cuts the value a line names as a credential', function (string $text, string $expected) {
    expect(MailQuote::of($text))->toBe($expected);
})->with([
    ['Usuário: leo | Senha: 1234 | Status: ativo', 'Usuário: leo | Senha: (ver na página) | Status: ativo'],
    ['A senha do banco: leo2026', 'A senha do banco: (ver na página)'],
    ['O token vence em 01/12/2027', 'O token vence em 01/12/2027'],
]);

it('opens the card a mail links to', function () {
    $item = WatchItem::factory()->create();

    $this->actingAs(admin())->get(route('watch.show', $item))->assertRedirect(route('watch.index', ['item' => $item->id]));
    $this->get(route('watch.index', ['item' => $item->id]))->assertOk()->assertSee('data-ak-watch-open', false);
    $this->get(route('watch.index', ['item' => 999999]))->assertOk()->assertDontSee('data-ak-watch-open', false);
});

it('writes to nobody when the setting is empty', function () {
    config(['watch.mail_to' => []]);
    WatchItem::factory()->create();

    $this->artisan('watch:notify')->assertSuccessful();
    Mail::assertNothingQueued();
    expect(WatchMail::count())->toBe(0);
});
