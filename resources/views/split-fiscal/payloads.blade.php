{{-- One execution's stored request and response, in the board's dialog —
     local data (split_fiscal_executions), already redacted when it was stored;
     opening it never calls Digibee. --}}
@use('App\Support\SplitFiscal\SplitFiscalDisplay', 'D')
@use('App\Support\SplitFiscal\SplitFiscalFlows')
@php
    $from = $step ? SplitFiscalFlows::system($digibeeBoard, $step['from'])['name'] : 'Origem';
    // Who really answered, when the board routes the call (SVL ⇄ ERP: the
    // store says SAP or Viasoft); otherwise the step's own receiver.
    $receiverKey = $step ? ($execution->destination ?? $step['to']) : null;
    $to = $step ? SplitFiscalFlows::system($digibeeBoard, $receiverKey)['name'] : 'Destino';
    // The request is what the sender handed Digibee; the response is what the
    // RECEIVER answered, which Digibee passes back: "o que a Promob devolveu à
    // Digibee" (the user's wording, 2026-12-02).
    $sender = $step ? SplitFiscalFlows::system($digibeeBoard, $step['from'])['phrase'] : 'a origem';
    $receiver = $step ? SplitFiscalFlows::system($digibeeBoard, $receiverKey)['phrase'] : 'o destino';
    $parts = [
        ['title' => 'Envio', 'subtitle' => "o que {$sender} mandou para a Digibee", 'payload' => D::payload($execution->request), 'icon' => 'arrow-up-tray'],
        ['title' => 'Resposta', 'subtitle' => "o que {$receiver} devolveu à Digibee", 'payload' => D::payload($execution->response), 'icon' => 'arrow-down-tray'],
    ];
    $chips = [
        'ok'   => 'border-cat-emerald-line bg-cat-emerald-soft text-cat-emerald-ink',
        'bad'  => 'border-crit-line bg-crit-soft text-crit',
        'warn' => 'border-cat-amber-line bg-cat-amber-soft text-cat-amber-ink',
    ];
@endphp

<div class="flex max-h-[85vh] flex-col">
    <div class="flex items-start justify-between gap-3 border-b border-line px-5 py-4">
        <div class="min-w-0">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-muted">{{ $process ?? $digibeeBoard->title() }}{{ $step ? ' · ' . $step['label'] : '' }}</p>
            <h2 class="mt-0.5 flex flex-wrap items-center gap-2 font-display text-base font-semibold text-ink">
                {{ D::local($execution->executed_at, 'd/m/Y H:i:s') }}
                <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-semibold {{ $chips[$execution->outcome->tone()] }}">
                    {{ $execution->outcome->label() }}{{ $execution->status_code ? ' · ' . $execution->status_code : '' }}
                </span>
                <span class="text-xs font-normal text-muted">{{ D::duration($execution->elapsed_ms) }}</span>
            </h2>
            <p class="mt-0.5 break-all font-mono text-[11px] text-muted">{{ $execution->pipeline }}{{ $execution->pipeline_version ? ' v' . $execution->pipeline_version : '' }} · execução {{ $execution->execution_key }}</p>
        </div>
        <x-forms.button type="button" variant="ghost" data-close class="!px-2 !py-1 text-xs">Fechar</x-forms.button>
    </div>

    @if ($step)
        <div class="flex items-center justify-center gap-2 border-b border-line bg-canvas px-5 py-3 text-xs text-muted">
            <x-split-fiscal.logo :system="$step['from']" class="h-6 w-auto" />
            <x-heroicon-s-arrow-long-right class="size-4" />
            <x-split-fiscal.logo system="digibee" class="h-6 w-auto" />
            <x-heroicon-s-arrow-long-right class="size-4" />
            <x-split-fiscal.logo :system="$receiverKey" class="h-6 w-auto" />
            <span class="ml-2"><strong class="text-body">{{ $from }}</strong> envia → <strong class="text-body">{{ $to }}</strong> recebe
                @if ($execution->destination && ($routing = SplitFiscalFlows::destinations($digibeeBoard)[$execution->destination]['detail'] ?? ''))
                    <span class="text-faint">· {{ $routing }}</span>
                @endif
            </span>
        </div>
    @endif

    @if ($execution->detail)
        <div @class([
            'flex items-start gap-2 border-b px-5 py-3 text-sm',
            'border-crit-line bg-crit-soft text-crit' => $execution->outcome->tone() === 'bad',
            'border-cat-amber-line bg-cat-amber-soft text-cat-amber-ink' => $execution->outcome->tone() === 'warn',
            'border-cat-emerald-line bg-cat-emerald-soft text-cat-emerald-ink' => $execution->outcome->tone() === 'ok',
        ])>
            <x-dynamic-component :component="$execution->outcome->tone() === 'ok' ? 'heroicon-o-check-circle' : 'heroicon-o-exclamation-circle'" class="mt-0.5 size-5 shrink-0" />
            <p><strong class="font-semibold">Mensagem:</strong> {{ $execution->detail }}</p>
        </div>
    @endif

    <div class="grid min-h-0 flex-1 gap-4 overflow-y-auto p-5 lg:grid-cols-2">
        @foreach ($parts as $part)
            <section class="flex min-w-0 flex-col">
                <h3 class="flex items-center gap-1.5 text-sm font-semibold text-ink">
                    <x-dynamic-component :component="'heroicon-o-' . $part['icon']" class="size-4 text-muted" />
                    {{ $part['title'] }}
                    <span class="font-normal text-muted">— {{ $part['subtitle'] }}</span>
                </h3>
                @if ($part['payload']['text'] === '')
                    <p class="mt-2 rounded-field border border-dashed border-line-2 px-3 py-6 text-center text-sm text-muted">A Digibee não registrou este payload.</p>
                @else
                    <pre class="mt-2 max-h-[55vh] min-h-24 overflow-auto rounded-field border border-line bg-canvas p-3 font-mono text-[11.5px] leading-relaxed whitespace-pre-wrap break-all text-ink">{{ $part['payload']['text'] }}</pre>
                    @if ($part['payload']['truncated'])
                        <p class="mt-1 text-[11px] text-hot">Payload muito grande — mostrando só o começo.</p>
                    @endif
                @endif
            </section>
        @endforeach
    </div>

    <div class="border-t border-line px-5 py-3 text-[11px] text-muted">
        {{ $digibeeBoard->config('privacy_note') }}
        @if (! $shared && auth()->user()?->canView(\App\Enums\AccessModule::Integrations))
            O log completo desta execução pode ser lido por um agente conectado ao MCP do iSol
            (chave {{ $execution->execution_key }}).
        @endif
    </div>
</div>
