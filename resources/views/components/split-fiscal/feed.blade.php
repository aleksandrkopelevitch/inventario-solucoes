{{-- "Últimas execuções" (App\View\Components\SplitFiscal\Feed): newest first,
     each row with its direction, reference, outcome and the button that opens
     the stored request and response in the page's own dialog. Paged by cursor;
     a page link swaps only this slot (data-ak-slot-link), so the cards and the
     chart are not drawn again for every page. --}}
@use('App\Support\SplitFiscal\SplitFiscalDisplay', 'D')
@use('App\Support\SplitFiscal\SplitFiscalFlows')
@php
    $chips = [
        'ok'   => 'border-cat-emerald-line bg-cat-emerald-soft text-cat-emerald-ink',
        'bad'  => 'border-crit-line bg-crit-soft text-crit',
        'warn' => 'border-cat-amber-line bg-cat-amber-soft text-cat-amber-ink',
    ];
@endphp

<section id="{{ $domId }}" class="rounded-card border border-line bg-surface shadow-card transition-opacity aria-busy:pointer-events-none aria-busy:opacity-60">
    @if ($executions->isEmpty())
        <div class="flex flex-col items-center gap-2 px-6 py-12 text-center">
            <x-heroicon-o-inbox class="size-10 text-faint" />
            <p class="font-semibold text-ink">{{ $filtered ? 'Nenhuma execução com esses filtros.' : 'Nenhuma execução no período.' }}</p>
            <p class="max-w-md text-sm text-muted">
                {{ $filtered ? 'Tente outro período, processo ou status.' : 'Assim que as pipelines rodarem, as execuções aparecem aqui — o painel lê a Digibee a cada 5 minutos.' }}
            </p>
        </div>
    @else
        <ul class="divide-y divide-line">
            @foreach ($executions as $execution)
                @php
                    $step = SplitFiscalFlows::step($board->digibeeBoard, $execution->pipeline);
                    $tone = $execution->outcome->tone();
                    // Who really answered, when the board routes the call (SVL ⇄ ERP: SAP or Viasoft).
                    $receiver = $step ? ($execution->destination ?? $step['to']) : null;
                @endphp
                <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 hover:bg-canvas/70 sm:px-5">
                    <div class="w-[88px] shrink-0">
                        <p class="font-mono text-sm font-semibold text-ink">{{ D::local($execution->executed_at, 'H:i:s') }}</p>
                        <p class="text-[11px] text-muted">{{ D::local($execution->executed_at, 'd/m/Y') }}</p>
                    </div>

                    @if ($step)
                        <div class="flex shrink-0 flex-col items-center gap-0.5" aria-label="{{ SplitFiscalFlows::system($board->digibeeBoard, $step['from'])['name'] }} para {{ SplitFiscalFlows::system($board->digibeeBoard, $receiver)['name'] }}">
                            <div class="flex items-center gap-1">
                                <x-split-fiscal.logo :system="$step['from']" class="h-5 w-auto" />
                                <x-heroicon-s-arrow-long-right class="size-4 text-faint" />
                                <x-split-fiscal.logo :system="$receiver" class="h-5 w-auto" />
                            </div>
                            @if ($execution->destination)
                                <span class="text-[10px] font-semibold text-muted">{{ SplitFiscalFlows::system($board->digibeeBoard, $execution->destination)['name'] }}</span>
                            @endif
                        </div>
                    @endif

                    <div class="min-w-0 flex-1 basis-48">
                        <p class="truncate text-sm font-medium text-ink">
                            {{ $step ? SplitFiscalFlows::processName($board->digibeeBoard, $step['process']) : $execution->pipeline }}
                            @if ($step)<span class="font-normal text-muted">· {{ $step['label'] }}</span>@endif
                        </p>
                        <p class="truncate font-mono text-[11px] text-muted">{{ $execution->pipeline }}@if ($execution->pipeline_version) v{{ $execution->pipeline_version }}@endif</p>
                        @if ($execution->detail)
                            <p @class(['mt-0.5 line-clamp-2 text-xs', 'text-crit' => $tone === 'bad', 'text-cat-amber-ink' => $tone === 'warn', 'text-cat-emerald-ink' => $tone === 'ok']) title="{{ $execution->detail }}">{{ $execution->detail }}</p>
                        @endif
                    </div>

                    <div class="w-52 shrink-0 max-sm:w-auto">
                        @if ($execution->reference)
                            <p class="text-[11px] text-muted">Referência</p>
                            <p class="line-clamp-2 text-xs font-semibold tabular-nums text-ink" title="{{ $execution->reference }}">{{ $execution->reference }}</p>
                        @endif
                    </div>

                    <div class="w-36 shrink-0 max-sm:w-auto">
                        <span class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] font-semibold {{ $chips[$tone] }}">
                            {{ $execution->outcome->label() }}@if ($execution->status_code) · {{ $execution->status_code }}@endif
                        </span>
                    </div>

                    <span class="w-16 shrink-0 text-right text-xs tabular-nums text-muted" title="Duração">{{ D::duration($execution->elapsed_ms) }}</span>

                    <x-forms.button type="button" variant="ghost" class="!px-2.5 !py-1.5 text-xs"
                        data-ak-modal-open="split-fiscal-modal" data-ak-modal-url="{{ $urls->execution($execution) }}">
                        <x-heroicon-o-code-bracket class="size-4" />
                        Ver envio e resposta
                    </x-forms.button>
                </li>
            @endforeach
        </ul>

        @if ($executions->hasPages())
            <nav class="flex items-center justify-between border-t border-line px-5 py-3 text-sm" aria-label="Paginação">
                @if ($executions->previousPageUrl())
                    <a href="{{ $executions->previousPageUrl() }}" data-ak-slot-link class="inline-flex items-center gap-1 font-medium text-accent hover:underline">
                        <x-heroicon-o-chevron-left class="size-4" /> Mais recentes
                    </a>
                @else
                    <span></span>
                @endif
                <span class="text-xs tabular-nums text-muted" title="Intervalo das execuções desta página">{{ D::span($executions) }}</span>
                @if ($executions->nextPageUrl())
                    <a href="{{ $executions->nextPageUrl() }}" data-ak-slot-link class="inline-flex items-center gap-1 font-medium text-accent hover:underline">
                        Mais antigas <x-heroicon-o-chevron-right class="size-4" />
                    </a>
                @else
                    <span></span>
                @endif
            </nav>
        @endif
    @endif

    {{-- Some pipeline in scope keeps its single executions less than the
         period (SplitFiscalBoard::detailNote()). --}}
    @if ($note)
        <p class="flex items-start gap-2 border-t border-line px-5 py-3 text-xs text-muted">
            <x-heroicon-o-information-circle class="mt-px size-4 shrink-0" />
            {{ $note }}
        </p>
    @endif
</section>
