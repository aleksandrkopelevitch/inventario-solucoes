<?php

use App\Actions\Mcp\RevertMcpWrite;
use App\Models\DocumentationChatMessage;
use App\Models\DocumentationPage;
use App\Models\McpWrite;
use App\Models\User;
use App\Support\GitbookRenderer;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

/*
 * The animated scenes were retired on 2026-12-03, and a data migration turned
 * every one already in a page into the Markdown its text was. These run that
 * migration's up() again over pages written in the old notation.
 */

function runSceneMigration(): void
{
    (require database_path('migrations/2026_12_03_142430_convert_documentation_scenes_to_markdown.php'))->up();
}

it('turns each kind of scene into Markdown and leaves the rest of the page alone', function () {
    $body = implode("\n", [
        '# Fluxo',
        'Antes da cena.',
        '{% scene type="steps" caption="Como um pedido chega ao SAP" %}',
        '{% step title="Loja recebe o pedido" %}',
        'O checkout chama a API.',
        '{% endstep %}',
        '{% step title="Digibee publica" highlight="true" icon="bolt" %}',
        'BAPI com até 3 tentativas.',
        '{% endstep %}',
        '{% endscene %}',
        '',
        '{% scene type="tree" %}',
        '{% node level="0" label="Leo" %}',
        '{% node level="2" label="TI" detail="Pula um nível" %}',
        '{% node level="1" label="Fiscal" %}',
        '{% endscene %}',
        '',
        '{% scene type="before-after" from="Hoje" to="Com a integração" %}',
        '{% change aspect="Pedido" before="Planilha | manual" after="Automático" %}',
        '{% change aspect="Fax" before="Enviado" after="" %}',
        '{% endscene %}',
        '',
        '{% scene type="compare" %}',
        '{% option name="Digibee" highlight="true" %}',
        '{% option name="CPI" detail="SAP" %}',
        '{% criterion name="Custo" %}',
        '+ Baixo',
        '- Alto',
        '{% endcriterion %}',
        '{% endscene %}',
        '',
        '{% scene type="timeline" %}',
        '{% event when="Jan/2026" title="Piloto" status="done" %}',
        'Uma loja.',
        '{% endevent %}',
        '{% event when="Mar/2026" title="Rollout" status="current" %}',
        '{% endevent %}',
        '{% endscene %}',
        '```',
        '{% scene type="steps" %}',
        '```',
        'Depois.',
    ]);
    $page = DocumentationPage::factory()->create(['documentation' => $body]);

    runSceneMigration();

    expect($page->fresh()->documentation)->toBe(implode("\n", [
        '# Fluxo',
        'Antes da cena.',
        '',
        '**Como um pedido chega ao SAP**',
        '',
        '1. **Loja recebe o pedido** — O checkout chama a API.',
        '2. **Digibee publica** — BAPI com até 3 tentativas.',
        '',
        '- **Leo**',
        '  - **TI** — Pula um nível',
        '  - **Fiscal**',
        '',
        '| Aspecto | Hoje | Com a integração |',
        '|---|---|---|',
        '| **Pedido** | Planilha \| manual | Automático |',
        '| **Fax** | Enviado | _deixa de existir_ |',
        '',
        '| Critério | Digibee _(recomendada)_ | CPI — SAP |',
        '|---|---|---|',
        '| **Custo** | ✅ Baixo | ❌ Alto |',
        '',
        '- **Jan/2026** — Piloto _(concluído)_: Uma loja.',
        '- **Mar/2026** — Rollout _(agora)_',
        '',
        // A scene inside a code fence is somebody writing ABOUT the notation.
        '```',
        '{% scene type="steps" %}',
        '```',
        'Depois.',
    ]));
});

it('keeps the page untouched when it has no scene, and a scene with no rows becomes nothing', function () {
    $plain = DocumentationPage::factory()->create(['documentation' => "Texto\r\n\r\nSem cena, com endscene no texto."]);
    $empty = DocumentationPage::factory()->create(['documentation' => "Antes\n\n{% scene type=\"steps\" %}\n{% endscene %}\n\nDepois"]);

    runSceneMigration();

    expect($plain->fresh()->documentation)->toBe("Texto\r\n\r\nSem cena, com endscene no texto.")
        ->and($empty->fresh()->documentation)->toBe("Antes\n\n\nDepois");
});

it('renders the converted Markdown with no trace of the scene notation', function () {
    $page = DocumentationPage::factory()->create(['documentation' => "{% scene type=\"steps\" %}\n{% step title=\"Um\" %}\na\n{% endstep %}\n{% step title=\"Dois\" %}\nb\n{% endstep %}\n{% endscene %}"]);

    runSceneMigration();
    $html = app(GitbookRenderer::class)->render($page->fresh()->documentation);

    expect($html)->toContain('<ol>')->toContain('<strong>Um</strong>')->not->toContain('{%')->not->toContain('ak-scene');
});

it('converts the bodies a pending Assiste IA draft or an MCP revert would put back', function () {
    $scene = "{% scene type=\"steps\" %}\n{% step title=\"Um\" %}\na\n{% endstep %}\n{% endscene %}";
    $page = DocumentationPage::factory()->create(['documentation' => 'Sem cena.']);

    $message = DocumentationChatMessage::factory()->assistant()->create(['draft' => "Rascunho\n\n{$scene}", 'existing_content' => $scene]);
    // A write that REMOVED a scene: the page no longer has it, so only the
    // write's `before` — what "Reverter" puts back — still does.
    $write = McpWrite::create([
        'tool'         => 'update_page',
        'subject_type' => $page->getMorphClass(),
        'subject_id'   => $page->id,
        'before'       => ['documentation' => "Antes\n\n{$scene}", 'title' => 'Página'],
        'after'        => ['documentation' => 'Sem cena.'],
    ]);

    runSceneMigration();

    expect($message->fresh()->draft)->toBe("Rascunho\n\n1. **Um** — a")
        ->and($message->fresh()->existing_content)->toBe('1. **Um** — a')
        ->and($write->fresh()->before)->toBe(['documentation' => "Antes\n\n1. **Um** — a", 'title' => 'Página'])
        ->and($write->fresh()->after)->toBe(['documentation' => 'Sem cena.'])
        ->and($page->fresh()->documentation)->toBe('Sem cena.');
});

it('still lets an MCP write that left a scene be reverted once both sides are converted', function () {
    $scene = "{% scene type=\"steps\" %}\n{% step title=\"Um\" %}\na\n{% endstep %}\n{% endscene %}";
    $page = DocumentationPage::factory()->create(['documentation' => "Novo\n\n{$scene}"]);
    $write = McpWrite::create([
        'tool'         => 'update_page',
        'subject_type' => $page->getMorphClass(),
        'subject_id'   => $page->id,
        'before'       => ['documentation' => 'Antigo'],
        'after'        => ['documentation' => "Novo\n\n{$scene}"],
    ]);

    runSceneMigration();

    expect(app(RevertMcpWrite::class)->handle($write->fresh(), User::factory()->admin()->create()))->toMatchArray(['reverted' => true])
        ->and($page->fresh()->documentation)->toBe('Antigo');
});
