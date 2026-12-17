{{-- The top of the Split Fiscal dashboard (App\View\Components\SplitFiscal\Board):
     freshness + "Atualizar agora", the three systems with the animated lanes
     between them, and the period in four numbers. The process cards and the
     activity chart are a slot of their own (Processes), BELOW the feed. Swapped
     by the refresh and the poll; the poll marker is keyed by the newest read
     shown, so a swap that brings a newer one restarts the loop on it. --}}
@use('App\Support\SplitFiscal\SplitFiscalDisplay', 'D')
@php
    $systemKeys = \App\Support\SplitFiscal\SplitFiscalFlows::systemKeys($board->digibeeBoard);
    $destinations = \App\Support\SplitFiscal\SplitFiscalFlows::destinations($board->digibeeBoard);

    $stale = $lastSucceeded === null || $lastSucceeded->finished_at->lt(now()->subMinutes(15));
    $failed = $lastSync !== null && $lastSync->error !== null;
@endphp

<section id="{{ $domId }}" class="space-y-5">
    <div hidden data-ak-poll="{{ $pollUrl }}" data-ak-poll-interval="{{ \App\View\Components\SplitFiscal\Board::POLL_INTERVAL_MS }}"
        data-ak-poll-max="{{ \App\View\Components\SplitFiscal\Board::POLL_MAX }}"
        data-ak-poll-give-up="O painel parou de se atualizar sozinho. Recarregue a página para continuar acompanhando."></div>

    {{-- Freshness and the refresh button. --}}
    <div class="flex flex-wrap items-center gap-x-4 gap-y-3 rounded-card border border-line bg-surface px-4 py-3 shadow-card sm:px-5">
        <span @class(['size-2.5 shrink-0 rounded-full', 'sf-live bg-cat-emerald text-cat-emerald' => ! $stale, 'bg-hot' => $stale])></span>
        <p class="text-sm text-body">
            @if ($lastSucceeded)
                Atualizado <strong class="font-semibold text-ink">{{ D::ago($lastSucceeded->finished_at) }}</strong>
                <span class="text-muted">({{ D::local($lastSucceeded->finished_at, 'd/m H:i') }})</span>
            @else
                <strong class="font-semibold text-ink">Ainda não houve nenhuma leitura da Digibee.</strong>
            @endif
            <span class="text-muted">· atualiza sozinho a cada 5 minutos</span>
        </p>

        <form id="split-fiscal-refresh-form" class="ml-auto">
            @csrf
            @foreach ($board->filters() as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <x-forms.button variant="glass" data-ak-ajax="split-fiscal-refresh-form" data-ak-action="{{ $urls->refresh() }}"
                data-ak-cooldown-until="{{ $cooldownUntil ? $cooldownUntil->getTimestamp() * 1000 : '' }}"
                data-ak-cooldown-text="Aguarde {s}s"
                class="!h-9 !px-3 !text-sm" title="Busca agora na Digibee as execuções mais recentes">
                <x-heroicon-o-arrow-path class="size-4" />
                <span data-ak-cooldown-label>Atualizar agora</span>
            </x-forms.button>
        </form>
    </div>

    @if ($failed)
        <div class="flex items-start gap-3 rounded-card border border-hot-line bg-hot-soft px-4 py-3 text-sm text-hot">
            <x-heroicon-o-exclamation-triangle class="mt-0.5 size-5 shrink-0" />
            <p>
                <strong class="font-semibold">A última leitura não deu certo</strong> ({{ D::local($lastSync->finished_at, 'd/m H:i') }}): {{ $lastSync->error }}
                @if ($lastSucceeded)
                    Os números abaixo são da leitura de {{ D::local($lastSucceeded->finished_at, 'd/m H:i') }}.
                @endif
            </p>
        </div>
    @endif

    {{-- A read that ran out of pages: the next ones carry on from where it
         stopped (SyncSplitFiscalExecutions), so this is a delay, not a hole. --}}
    @if ($lastSucceeded?->truncated)
        <div class="flex items-start gap-3 rounded-card border border-hot-line bg-hot-soft px-4 py-3 text-sm text-hot">
            <x-heroicon-o-clock class="mt-0.5 size-5 shrink-0" />
            <p>
                <strong class="font-semibold">A leitura está atrasada.</strong>
                A Digibee tinha mais execuções do que cabem numa leitura: o painel já tem tudo até {{ D::local($lastSucceeded->window_to, 'd/m H:i') }}, e as próximas leituras buscam o resto.
            </p>
        </div>
    @endif

    {{-- The three systems, and how much went through each. --}}
    <div class="relative overflow-hidden rounded-card border border-line bg-surface px-4 py-6 shadow-card sm:px-6">
        <div class="pointer-events-none absolute inset-x-0 top-0 h-1 bg-linear-to-r from-[#0a6ab6] via-[#6c1cf2] to-[#3d4146] opacity-80"></div>

        <div class="grid items-center gap-5 md:grid-cols-[1fr_minmax(48px,120px)_1fr_minmax(48px,120px)_1fr]">
            @foreach ($systemKeys as $key)
                @php
                    $numbers = $systems[$key];
                @endphp
                <div class="flex flex-col items-center gap-3 text-center">
                    <div @class([
                        'flex h-20 w-full max-w-[220px] items-center justify-center rounded-card border px-4',
                        'border-[#cfc0fb] bg-[#f5f0ff]' => $key === 'digibee',
                        'border-line bg-canvas' => $key !== 'digibee',
                    ])>
                        <x-split-fiscal.logo :system="$key" variant="full" class="h-11 w-auto max-w-full" />
                    </div>
                    @if ($key === 'digibee')
                        <p class="text-sm text-body">
                            <strong class="font-display text-2xl font-bold text-ink">{{ D::number($numbers['total']) }}</strong><br>
                            <span class="text-muted">execuções intermediadas</span>
                            @if ($numbers['errors'] > 0)
                                <span class="mt-1 block font-semibold text-crit">{{ D::number($numbers['errors']) }} com erro</span>
                            @endif
                        </p>
                    @else
                        <p class="text-sm text-body">
                            <span class="block"><strong class="font-semibold text-ink">{{ D::number($numbers['sent']) }}</strong> <span class="text-muted">envios</span></span>
                            <span class="block"><strong class="font-semibold text-ink">{{ D::number($numbers['received']) }}</strong> <span class="text-muted">recebimentos</span></span>
                        </p>
                        {{-- A receiver the board routes (SVL ⇄ ERP's "ERP"): who really took them. --}}
                        @if ($numbers['by'] !== [])
                            <ul class="w-full max-w-[240px] space-y-1.5 border-t border-line pt-2.5 text-left">
                                @foreach ($numbers['by'] as $destination => $count)
                                    @php
                                        $routed = $destinations[$destination] ?? null;
                                    @endphp
                                    <li class="flex items-center gap-2 text-xs">
                                        <x-split-fiscal.logo :system="$destination" class="h-5 w-auto shrink-0" />
                                        <span class="min-w-0 flex-1">
                                            <strong class="font-semibold text-ink">{{ $routed['name'] ?? $destination }}</strong>
                                            @if ($routed['detail'] ?? '')<span class="block text-[10.5px] leading-tight text-muted">{{ $routed['detail'] }}</span>@endif
                                        </span>
                                        <strong class="font-semibold tabular-nums text-ink">{{ D::number($count) }}</strong>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @endif
                </div>

                @unless ($loop->last)
                    {{-- Decorative: data goes both ways between every pair. --}}
                    <div class="hidden flex-col gap-3 text-accent md:flex" aria-hidden="true">
                        <div class="flex items-center">
                            <div class="sf-lane flex-1">
                                <span class="sf-dot"></span><span class="sf-dot" style="animation-delay: 1.3s"></span>
                            </div>
                            <x-heroicon-s-chevron-right class="-ml-1 size-3.5" />
                        </div>
                        <div class="flex items-center">
                            <x-heroicon-s-chevron-left class="-mr-1 size-3.5" />
                            <div class="sf-lane sf-lane--back flex-1">
                                <span class="sf-dot" style="animation-delay: .6s"></span><span class="sf-dot" style="animation-delay: 1.9s"></span>
                            </div>
                        </div>
                    </div>
                @endunless
            @endforeach
        </div>
    </div>

    {{-- The period in four numbers. --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @php
            $tiles = [
            ['label' => 'Execuções', 'value' => D::number($totals['total']), 'hint' => $periodLabel, 'class' => 'text-ink', 'icon' => 'arrows-right-left'],
            ['label' => 'Taxa de sucesso', 'value' => $totals['rate'] === null ? '—' : $totals['rate'] . '%', 'hint' => 'entre as que responderam', 'class' => 'text-cat-emerald-ink', 'icon' => 'check-circle'],
            ['label' => 'Com erro', 'value' => D::number($totals['error']), 'hint' => $totals['error'] > 0 ? 'veja em “Últimas execuções”' : 'nenhum erro no período', 'class' => $totals['error'] > 0 ? 'text-crit' : 'text-ink', 'icon' => 'x-circle'],
            ['label' => 'Sem confirmação', 'value' => D::number($totals['unknown']), 'hint' => 'responderam sem dizer se deu certo', 'class' => $totals['unknown'] > 0 ? 'text-cat-amber-ink' : 'text-ink', 'icon' => 'question-mark-circle'],
            ];
        @endphp
        @foreach ($tiles as $tile)
            <div class="rounded-card border border-line bg-surface px-4 py-3.5 shadow-card">
                <p class="flex items-center gap-1.5 text-xs font-medium text-muted">
                    <x-dynamic-component :component="'heroicon-o-' . $tile['icon']" class="size-4" />
                    {{ $tile['label'] }}
                </p>
                <p class="mt-1 font-display text-[28px] font-bold leading-none tracking-tight {{ $tile['class'] }}">{{ $tile['value'] }}</p>
                <p class="mt-1.5 text-[11px] text-muted">{{ $tile['hint'] }}</p>
            </div>
        @endforeach
    </div>
</section>
