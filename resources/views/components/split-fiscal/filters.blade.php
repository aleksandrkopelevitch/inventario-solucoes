{{-- The feed's filters, a plain GET form: a filtered board is a URL that can be
     pasted. Sits between the two swapped slots (Board, Feed), outside both, so
     a poll landing while somebody types keeps what they typed. --}}
@props(['board', 'urls'])

<form method="GET" action="{{ $urls->page() }}" {{ $attributes->merge(['class' => 'flex flex-wrap items-end gap-3']) }}>
    <h2 class="mr-auto self-center font-display text-lg font-semibold text-ink">Últimas execuções</h2>

    <x-forms.select name="period" auto aria-label="Período">
        @foreach (\App\Services\SplitFiscal\SplitFiscalBoard::PERIODS as $key => [$label])
            <option value="{{ $key }}" @selected($board->period === $key)>{{ $label }}</option>
        @endforeach
    </x-forms.select>

    <x-forms.select name="process" auto aria-label="Processo">
        <option value="">Todos os processos</option>
        @foreach (\App\Support\SplitFiscal\SplitFiscalFlows::processes() as $key => $process)
            <option value="{{ $key }}" @selected($board->process === $key)>{{ $process['name'] }}</option>
        @endforeach
    </x-forms.select>

    <x-forms.select name="status" auto aria-label="Status">
        @foreach (\App\Services\SplitFiscal\SplitFiscalBoard::STATUSES as $key => $label)
            <option value="{{ $key }}" @selected($board->status === $key)>{{ $label }}</option>
        @endforeach
    </x-forms.select>

    <div class="w-56">
        <x-forms.input name="reference" :value="$board->reference" placeholder="Nota, pedido ou erro…" aria-label="Buscar por nota, pedido ou mensagem de erro" />
    </div>

    <x-forms.button class="!h-[38px] !text-sm">
        <x-heroicon-o-funnel class="size-4" /> Filtrar
    </x-forms.button>

    @if ($board->filters() !== [])
        <a href="{{ $urls->page() }}" class="self-center text-xs font-medium text-accent hover:underline">Limpar filtros</a>
    @endif
</form>
