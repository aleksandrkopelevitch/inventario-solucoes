{{-- The feed's filters, a plain GET form: a filtered board is a URL that can be
     pasted. Sits between the swapped slots (Board above, Feed below), outside
     both, so a poll landing while somebody types keeps what they typed.

     Every way out of it — the form's action, "Limpar filtros", the feed's
     pages — ends in `#ultimas-execucoes`, so the reloaded page lands on the
     filters instead of back at the top. A GET form keeps its action's
     fragment while replacing its query. --}}
@props(['board', 'urls'])
@php
    $destinations = \App\Support\SplitFiscal\SplitFiscalFlows::destinations($board->digibeeBoard);
@endphp

<form method="GET" action="{{ $urls->page() }}#ultimas-execucoes" id="ultimas-execucoes" {{ $attributes->merge(['class' => 'flex scroll-mt-6 flex-wrap items-end gap-3']) }}>
    <h2 class="mr-auto self-center font-display text-lg font-semibold text-ink">Últimas execuções</h2>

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
                <option value="{{ $key }}" @selected($board->destination === $key)>{{ $destination['name'] }}{{ $destination['detail'] ? ' — ' . $destination['detail'] : '' }}</option>
            @endforeach
        </x-forms.select>
    @endif

    <div class="w-56">
        <x-forms.input name="reference" :value="$board->reference" placeholder="{{ $board->digibeeBoard->config('search_placeholder') }}" aria-label="Buscar por referência ou mensagem de erro" />
    </div>

    <x-forms.button class="!h-[38px] !text-sm">
        <x-heroicon-o-funnel class="size-4" /> Filtrar
    </x-forms.button>

    @if ($board->filters() !== [])
        <a href="{{ $urls->page() }}#ultimas-execucoes" class="self-center text-xs font-medium text-accent hover:underline">Limpar filtros</a>
    @endif
</form>
