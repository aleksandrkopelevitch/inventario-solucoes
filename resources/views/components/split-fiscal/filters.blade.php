{{-- The feed's filters, a plain GET form: a filtered board is a URL that can be
     pasted. Sits between the swapped slots (Board above, Feed below), outside
     both, so a poll landing while somebody types keeps what they typed.

     Every way out of it — the form's action, "Limpar filtros", the feed's
     pages — ends in `#ultimas-execucoes`, so the reloaded page lands on the
     filters instead of back at the top. A GET form keeps its action's
     fragment while replacing its query.

     The same form sits above a board's table (`$table`, split-fiscal/table):
     there it filters the table, and its other button goes back to the feed.
     On the board, each table's button SUBMITS the form to the table
     (`formaction`), so what is typed in the form is what the table shows. --}}
@props(['board', 'urls', 'table' => null])
@php
    $destinations = \App\Support\SplitFiscal\SplitFiscalFlows::destinations($board->digibeeBoard);
    $tables = \App\Support\SplitFiscal\BoardTable::all($board->digibeeBoard);
    $action = $table ? route($board->digibeeBoard->route('tables.show'), $table->key) : $urls->page();
@endphp

<form method="GET" action="{{ $action }}#ultimas-execucoes" id="ultimas-execucoes" {{ $attributes->merge(['class' => 'scroll-mt-6 space-y-3']) }}>
    {{-- The heading has a row of its own: beside four selects it pushed the
         search box onto a half-empty second line. Below it the controls wrap,
         and the search box takes whatever width the line has left. --}}
    <div class="flex items-center justify-between gap-3">
        <h2 class="font-display text-lg font-semibold text-ink">{{ $table ? 'Filtros' : 'Últimas execuções' }}</h2>
        @if ($board->filters() !== [])
            <a href="{{ $action }}#ultimas-execucoes" class="text-xs font-medium text-accent hover:underline">Limpar filtros</a>
        @endif
    </div>

    <div class="flex flex-wrap items-center gap-3">
        <x-forms.select name="period" auto aria-label="Período">
            @foreach (\App\Services\SplitFiscal\SplitFiscalBoard::PERIODS as $key => [$label])
                <option value="{{ $key }}" @selected($board->period === $key)>{{ $label }}</option>
            @endforeach
        </x-forms.select>

        <x-forms.select name="process" auto aria-label="Processo">
            <option value="">Todos os processos</option>
            @foreach (\App\Support\SplitFiscal\SplitFiscalFlows::processes($board->digibeeBoard) as $key => $process)
                <option value="{{ $key }}" @selected($board->process === $key)>{{ $process['name'] }}</option>
            @endforeach
        </x-forms.select>

        <x-forms.select name="status" auto aria-label="Status">
            @foreach (\App\Services\SplitFiscal\SplitFiscalBoard::STATUSES as $key => $label)
                <option value="{{ $key }}" @selected($board->status === $key)>{{ $label }}</option>
            @endforeach
        </x-forms.select>

        {{-- Only on a board that routes its calls (SVL ⇄ ERP: SAP or Viasoft, by store). --}}
        @if ($destinations !== [])
            <x-forms.select name="destination" auto aria-label="Destino">
                <option value="">Todos os destinos</option>
                @foreach ($destinations as $key => $destination)
                    <option value="{{ $key }}" @selected($board->destination === $key)>{{ $destination['name'] }}{{ $destination['detail'] ? ' · ' . $destination['detail'] : '' }}</option>
                @endforeach
            </x-forms.select>
        @endif

        <div class="min-w-52 flex-1">
            <x-forms.input name="reference" :value="$board->reference" placeholder="{{ $board->digibeeBoard->config('search_placeholder') }}" aria-label="Buscar por referência ou mensagem de erro" />
        </div>

        <x-forms.button class="!h-[38px] !text-sm">
            <x-heroicon-o-funnel class="size-4" /> Filtrar
        </x-forms.button>

        @if ($table)
            <x-forms.button variant="glass" class="!h-[38px] !text-sm" formaction="{{ $urls->page() }}#ultimas-execucoes">
                <x-heroicon-o-queue-list class="size-4" /> Ver execuções
            </x-forms.button>
        @else
            @foreach ($tables as $boardTable)
                <x-forms.button variant="glass" class="!h-[38px] !text-sm" formaction="{{ route($board->digibeeBoard->route('tables.show'), $boardTable->key) }}#ultimas-execucoes" title="{{ $boardTable->description }}">
                    <x-heroicon-o-table-cells class="size-4" /> {{ $boardTable->title }}
                </x-forms.button>
            @endforeach
        @endif
    </div>
</form>
