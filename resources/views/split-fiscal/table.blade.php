{{-- A board's table (App\Support\SplitFiscal\BoardTable): one pipeline's
     request fields, one execution per row, under the feed's own filters — the
     form above is the board's, pointed at this page. "Exportar CSV" downloads
     every row those filters select, not only the page on screen. --}}
@use('App\Support\SplitFiscal\SplitFiscalDisplay', 'D')
@php
    $digibeeBoard = $board->digibeeBoard;
    $chips = [
        'ok'   => 'border-cat-emerald-line bg-cat-emerald-soft text-cat-emerald-ink',
        'bad'  => 'border-crit-line bg-crit-soft text-crit',
        'warn' => 'border-cat-amber-line bg-cat-amber-soft text-cat-amber-ink',
    ];
    $period = \App\Services\SplitFiscal\SplitFiscalBoard::PERIODS[$board->period][3] ?? '';
@endphp
<x-layouts.layout :title="$table->title . ' · ' . $digibeeBoard->title()">
    <x-ui.hero-panel compact class="mb-6">
        <x-ui.page-header :eyebrow="'Monitoramento Digibee · ' . $digibeeBoard->title()" :title="$table->title" :description="$table->description">
            <x-slot:actions>
                <x-forms.button variant="glass" class="!h-9 !text-sm" :href="route($digibeeBoard->route('tables.export'), ['table' => $table->key] + $board->filters())">
                    <x-heroicon-o-arrow-down-tray class="size-4" /> Exportar CSV
                </x-forms.button>
            </x-slot:actions>
        </x-ui.page-header>
    </x-ui.hero-panel>

    <div class="space-y-6">
        <x-split-fiscal.filters :board="$board" :urls="$urls" :table="$table" />

        <section class="rounded-card border border-line bg-surface shadow-card">
            <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-line px-4 py-3 sm:px-5">
                <p class="text-sm text-ink">
                    <span class="font-semibold tabular-nums">{{ D::number($total) }}</span>
                    {{ $total === 1 ? 'execução' : 'execuções' }} de <span class="font-mono text-xs">{{ $table->pipeline }}</span> {{ $period }}
                </p>
                <p class="text-xs text-muted">
                    Decimais com vírgula: o SAP envia “5.900” para 5,90.
                    @if ($total > \App\Support\SplitFiscal\BoardTable::CSV_MAX_ROWS)
                        O CSV traz as {{ D::number(\App\Support\SplitFiscal\BoardTable::CSV_MAX_ROWS) }} mais recentes, o limite do Excel: use os filtros para recortar.
                    @endif
                </p>
            </div>

            @if ($rows->isEmpty())
                <div class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                    <x-heroicon-o-table-cells class="size-10 text-faint" />
                    <p class="font-semibold text-ink">Nenhuma linha com esses filtros.</p>
                    <p class="max-w-md text-sm text-muted">Tente outro período, status ou busca — ou “Todos os processos”: a tabela só lê {{ $table->pipeline }}.</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-canvas text-[11px] font-semibold uppercase tracking-wide text-muted">
                            <tr>
                                <th scope="col" class="whitespace-nowrap px-4 py-2.5 sm:pl-5">Data/hora</th>
                                <th scope="col" class="whitespace-nowrap px-4 py-2.5">Situação</th>
                                @foreach ($table->columns as $column)
                                    <th scope="col" @class(['whitespace-nowrap px-4 py-2.5 font-mono normal-case tracking-normal', 'text-right' => $column['decimal']])>{{ $column['label'] }}</th>
                                @endforeach
                                <th scope="col" class="px-4 py-2.5 sm:pr-5"><span class="sr-only">Payload</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($rows as $execution)
                                @php
                                    $tone = $execution->outcome->tone();
                                @endphp
                                <tr class="hover:bg-canvas/70">
                                    <td class="whitespace-nowrap px-4 py-2 font-mono text-xs text-ink sm:pl-5">{{ D::local($execution->executed_at, 'd/m/Y H:i:s') }}</td>
                                    <td class="whitespace-nowrap px-4 py-2">
                                        <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-semibold {{ $chips[$tone] }}" @if ($execution->detail) title="{{ $execution->detail }}" @endif>{{ $execution->outcome->label() }}</span>
                                    </td>
                                    @foreach ($table->cells($execution) as $index => $cell)
                                        <td @class(['whitespace-nowrap px-4 py-2 font-mono text-xs tabular-nums text-ink', 'text-right' => array_values($table->columns)[$index]['decimal']])>{{ $cell }}</td>
                                    @endforeach
                                    <td class="px-4 py-1.5 text-right sm:pr-5">
                                        <x-forms.button type="button" variant="ghost" class="!px-2 !py-1 text-xs"
                                            data-ak-modal-open="split-fiscal-modal" data-ak-modal-url="{{ $urls->execution($execution) }}" title="Ver envio e resposta">
                                            <x-heroicon-o-code-bracket class="size-4" />
                                            <span class="sr-only">Ver envio e resposta</span>
                                        </x-forms.button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($rows->hasPages())
                    <nav class="flex items-center justify-between border-t border-line px-5 py-3 text-sm" aria-label="Paginação">
                        @if ($rows->previousPageUrl())
                            <a href="{{ $rows->previousPageUrl() }}" class="inline-flex items-center gap-1 font-medium text-accent hover:underline">
                                <x-heroicon-o-chevron-left class="size-4" /> Mais recentes
                            </a>
                        @else
                            <span></span>
                        @endif
                        <span class="text-xs tabular-nums text-muted" title="Intervalo das execuções desta página">{{ D::span($rows) }}</span>
                        @if ($rows->nextPageUrl())
                            <a href="{{ $rows->nextPageUrl() }}" class="inline-flex items-center gap-1 font-medium text-accent hover:underline">
                                Mais antigas <x-heroicon-o-chevron-right class="size-4" />
                            </a>
                        @else
                            <span></span>
                        @endif
                    </nav>
                @endif
            @endif

            @if ($note)
                <p class="flex items-start gap-2 border-t border-line px-5 py-3 text-xs text-muted">
                    <x-heroicon-o-information-circle class="mt-px size-4 shrink-0" />
                    {{ $note }}
                </p>
            @endif
        </section>
    </div>

    <x-split-fiscal.payload-dialog />
</x-layouts.layout>
