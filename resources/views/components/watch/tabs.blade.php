{{-- The views of "Acompanhamento". --}}
@php
    $tabs = array_filter([
        ['watch.index', 'Painel', null],
        ['watch.stale', 'Possivelmente antigos', 'stale'],
        ['watch.outside', 'Fora do critério', 'outside'],
        ['watch.rules', 'Regras', null],
        auth()->user()?->can('administer', \App\Models\WatchItem::class) ? ['watch.notebooks', 'Cadernos acompanhados', null] : null,
    ]);
@endphp

<nav class="mb-4 flex flex-wrap gap-1" aria-label="Acompanhamento">
    @foreach ($tabs as [$route, $label, $count])
        <a href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif
            @class([
                'rounded-full px-3.5 py-1.5 text-sm font-medium transition-colors',
                'bg-accent-soft text-accent ring-1 ring-accent-line' => request()->routeIs($route),
                'text-muted hover:bg-raised hover:text-ink' => ! request()->routeIs($route),
            ])>
            {{ $label }}
            @if ($count)
                <x-watch.tab-count :of="$count" />
            @endif
        </a>
    @endforeach
</nav>
