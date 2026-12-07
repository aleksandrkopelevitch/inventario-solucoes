{{-- The views of "Acompanhamento". The old ones carry their count: it is a pile somebody has to look at. --}}
@php
    $stale = \App\Models\WatchItem::query()->watched()->stale()->count();
    $tabs = array_filter([
        ['watch.index', 'Painel', null],
        ['watch.stale', 'Possivelmente antigos', $stale],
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
                <span class="ml-1 text-xs tabular-nums text-muted">{{ $count }}</span>
            @endif
        </a>
    @endforeach
</nav>
