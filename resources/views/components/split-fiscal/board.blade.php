{{-- The top of the Split Fiscal dashboard (App\View\Components\SplitFiscal\Board):
     freshness + "Atualizar agora", the three systems, a card per process with
     its steps drawn as lanes between the logos, and the activity chart. Swapped
     whole by the refresh and the poll; the poll marker is keyed by the newest
     read shown, so a swap that brings a newer one restarts the loop on it. --}}
@use('App\Support\SplitFiscal\SplitFiscalDisplay', 'D')
@use('App\Support\SplitFiscal\SplitFiscalFlows')
@php
    $systemKeys = array_keys((array) config('split_fiscal.systems'));
    $left = $systemKeys[0];
    $right = $systemKeys[count($systemKeys) - 1];

    $tones = [
        'ok'   => ['lane' => 'text-cat-emerald', 'chip' => 'border-cat-emerald-line bg-cat-emerald-soft text-cat-emerald-ink', 'dot' => 'bg-cat-emerald'],
        'bad'  => ['lane' => 'text-crit', 'chip' => 'border-crit-line bg-crit-soft text-crit', 'dot' => 'bg-crit'],
        'warn' => ['lane' => 'text-cat-amber', 'chip' => 'border-cat-amber-line bg-cat-amber-soft text-cat-amber-ink', 'dot' => 'bg-cat-amber'],
        'idle' => ['lane' => 'text-faint', 'chip' => 'border-line bg-canvas text-muted', 'dot' => 'bg-faint'],
    ];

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

    {{-- One card per process; each step is a lane between the logos, through Digibee. --}}
    <div class="grid gap-4 xl:grid-cols-3">
        @foreach ($processes as $process)
            <article class="flex flex-col rounded-card border border-line bg-surface shadow-card">
                <header class="border-b border-line px-5 py-4">
                    <h3 class="font-display text-base font-semibold text-ink">{{ $process['name'] }}</h3>
                    <p class="mt-0.5 text-[13px] text-muted">{{ $process['description'] }}</p>
                </header>

                <div class="flex flex-1 flex-col gap-3 p-4">
                    @foreach ($process['steps'] as $i => $step)
                        @php
                            $stats = $process['stats'][$i];
                            $tone = $stats['total'] === 0 ? 'idle' : ($stats['last_outcome']?->tone() ?? 'idle');
                            $back = $step['from'] === $right;
                            $from = SplitFiscalFlows::system($step['from'])['name'];
                            $to = SplitFiscalFlows::system($step['to'])['name'];
                        @endphp
                        <div class="rounded-field border border-line bg-canvas/70 p-3.5">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-ink">
                                        @if (count($process['steps']) > 1)<span class="text-muted">{{ $i + 1 }}.</span>@endif
                                        {{ $step['label'] }}
                                    </p>
                                    <p class="truncate font-mono text-[11px] text-muted" title="Pipeline na Digibee">{{ $step['pipeline'] }}</p>
                                </div>
                                <span class="inline-flex shrink-0 items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] font-semibold {{ $tones[$tone]['chip'] }}">
                                    <span class="size-1.5 rounded-full {{ $tones[$tone]['dot'] }}"></span>
                                    {{ $stats['total'] === 0 ? 'Sem execuções' : 'Última: ' . $stats['last_outcome']->label() }}
                                </span>
                            </div>

                            {{-- The lane: left system → Digibee → right system, dots running the way the data goes. --}}
                            <div class="mt-3.5 flex items-center gap-1.5 {{ $tones[$tone]['lane'] }}"
                                aria-label="{{ $from }} envia para {{ $to }}, passando pela Digibee">
                                <x-split-fiscal.logo :system="$left" class="h-6 w-auto shrink-0" />
                                @foreach ([0, 1] as $segment)
                                    <div class="flex min-w-6 flex-1 items-center">
                                        @if ($back)<x-heroicon-s-chevron-left class="-mr-1 size-3 shrink-0" />@endif
                                        <div @class(['sf-lane flex-1', 'sf-lane--back' => $back, 'sf-lane--idle' => $tone === 'idle'])>
                                            <span class="sf-dot" style="animation-delay: {{ $segment * 0.5 }}s"></span>
                                            <span class="sf-dot" style="animation-delay: {{ 1.3 + $segment * 0.5 }}s"></span>
                                        </div>
                                        @unless ($back)<x-heroicon-s-chevron-right class="-ml-1 size-3 shrink-0" />@endunless
                                    </div>
                                    @if ($segment === 0)
                                        <x-split-fiscal.logo system="digibee" class="h-6 w-auto shrink-0" />
                                    @endif
                                @endforeach
                                <x-split-fiscal.logo :system="$right" class="h-6 w-auto shrink-0" />
                            </div>
                            <p class="mt-1.5 text-center text-[11px] text-muted"><strong class="font-semibold text-body">{{ $from }}</strong> envia → <strong class="font-semibold text-body">{{ $to }}</strong> recebe</p>
                            @if ($step['kind'] === 'ida' && count($process['steps']) > 1)
                                <p class="mt-1 text-center text-[10.5px] text-faint">“Aceita” = o {{ $to }} recebeu e colocou na fila; o lançamento é confirmado no retorno.</p>
                            @endif

                            <dl class="mt-3 grid grid-cols-4 gap-2 border-t border-line pt-3 text-center">
                                <div>
                                    <dt class="text-[10.5px] text-muted">Execuções</dt>
                                    <dd class="text-sm font-semibold text-ink">{{ D::number($stats['total']) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-[10.5px] text-muted" title="{{ $step['kind'] === 'ida' ? 'Recebidas pelo ' . $to . ' (na fila para processar)' : 'Processadas com sucesso' }}">{{ $step['kind'] === 'ida' ? 'Aceitas' : 'Sucesso' }}</dt>
                                    <dd class="text-sm font-semibold text-cat-emerald-ink">{{ D::number($stats['success']) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-[10.5px] text-muted">Erro</dt>
                                    <dd @class(['text-sm font-semibold', 'text-crit' => $stats['error'] > 0, 'text-ink' => $stats['error'] === 0])>{{ D::number($stats['error']) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-[10.5px] text-muted">Tempo médio</dt>
                                    <dd class="text-sm font-semibold text-ink">{{ D::duration($stats['avg_ms']) }}</dd>
                                </div>
                            </dl>
                            @if ($stats['last_at'])
                                <p class="mt-2 text-[11px] text-muted">
                                    Última execução {{ D::ago($stats['last_at']) }} ({{ D::local($stats['last_at'], 'd/m H:i') }})
                                    @if ($stats['unknown'] > 0) · {{ D::number($stats['unknown']) }} sem confirmação @endif
                                </p>
                            @elseif ($step['kind'] === 'retorno')
                                {{-- The returns are where the ERP says whether it really posted the
                                     document; none at all is the finding, not a quiet zero. --}}
                                <p class="mt-2 flex items-start gap-1.5 rounded-field border border-cat-amber-line bg-cat-amber-soft px-2.5 py-2 text-[11px] text-cat-amber-ink">
                                    <x-heroicon-o-exclamation-triangle class="size-4 shrink-0" />
                                    <span>O {{ $from }} não devolveu nenhum resultado {{ $periodPhrase }}. Sem o retorno, o {{ $to }} não fica sabendo se a nota foi de fato lançada.</span>
                                </p>
                            @else
                                <p class="mt-2 text-[11px] text-muted">Nenhuma execução {{ $periodPhrase }}.</p>
                            @endif

                            @if ($stats['errors'] !== [])
                                <div class="mt-2.5 border-t border-line pt-2.5">
                                    <p class="text-[10.5px] font-semibold uppercase tracking-wide text-muted">Principais erros</p>
                                    <ul class="mt-1 space-y-1">
                                        @foreach ($stats['errors'] as $error)
                                            <li class="flex items-start gap-2 text-[11.5px] leading-snug">
                                                <span class="mt-px shrink-0 rounded-full bg-crit-soft px-1.5 font-semibold tabular-nums text-crit">{{ D::number($error['count']) }}×</span>
                                                <span class="line-clamp-2 text-body" title="{{ $error['detail'] }}">{{ $error['detail'] }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </article>
        @endforeach
    </div>

    {{-- Activity over the period: a stopped flow or a burst of errors, at a glance. --}}
    <div class="rounded-card border border-line bg-surface px-4 py-4 shadow-card sm:px-5">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h3 class="font-display text-base font-semibold text-ink">
                Atividade
                <span class="text-sm font-normal text-muted">· {{ mb_strtolower($periodLabel) }}{{ $board->process ? ' · ' . SplitFiscalFlows::processName($board->process) : '' }}, por {{ $activity['hours'] === 1 ? 'hora' : $activity['hours'] . ' horas' }}</span>
            </h3>
            <ul class="flex items-center gap-3 text-[11px] text-muted">
                <li class="flex items-center gap-1"><span class="size-2 rounded-sm bg-cat-emerald"></span> Sucesso</li>
                <li class="flex items-center gap-1"><span class="size-2 rounded-sm bg-crit"></span> Erro</li>
                <li class="flex items-center gap-1"><span class="size-2 rounded-sm bg-cat-amber"></span> Sem confirmação</li>
            </ul>
        </div>

        @php
            $labelEvery = (int) max(1, ceil(count($activity['buckets']) / 8));
        @endphp
        <div class="mt-4 flex h-32 items-end gap-[3px]" role="img" aria-label="Execuções por período: {{ D::number($totals['total']) }} no total">
            @foreach ($activity['buckets'] as $bucket)
                @php
                    $height = $bucket['total'] === 0 ? 0 : max(4, round($bucket['total'] * 100 / $activity['max']));
                    $title = D::local($bucket['at'], 'd/m H') . 'h — ' . $bucket['total'] . ' execuç' . ($bucket['total'] === 1 ? 'ão' : 'ões')
                        . ($bucket['error'] ? ", {$bucket['error']} com erro" : '') . ($bucket['unknown'] ? ", {$bucket['unknown']} sem confirmação" : '');
                @endphp
                <div class="group relative flex h-full flex-1 flex-col justify-end" title="{{ $title }}">
                    @if ($bucket['total'] === 0)
                        <div class="h-[2px] rounded-full bg-line"></div>
                    @else
                        <div class="flex flex-col overflow-hidden rounded-t-[3px] transition-opacity group-hover:opacity-80" style="height: {{ $height }}%">
                            @if ($bucket['error'])<div class="bg-crit" style="flex: {{ $bucket['error'] }} 1 0"></div>@endif
                            @if ($bucket['unknown'])<div class="bg-cat-amber" style="flex: {{ $bucket['unknown'] }} 1 0"></div>@endif
                            @if ($bucket['success'])<div class="bg-cat-emerald" style="flex: {{ $bucket['success'] }} 1 0"></div>@endif
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
        <div class="mt-1.5 flex gap-[3px] border-t border-line pt-1.5">
            @foreach ($activity['buckets'] as $bucket)
                <div class="flex-1 overflow-visible whitespace-nowrap text-[10px] text-muted">
                    @if ($loop->index % $labelEvery === 0)
                        {{ $activity['hours'] === 1 ? D::local($bucket['at'], 'H') . 'h' : D::local($bucket['at'], 'd/m') }}
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</section>
