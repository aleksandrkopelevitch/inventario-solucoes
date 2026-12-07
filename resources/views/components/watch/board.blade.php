{{-- App\View\Components\Watch\Board. Each column is a disclosure: the ones of the
     work itself start open, and watch-groups.js remembers what a person opened or
     closed. With a filter on, everything found is in sight. --}}
<div id="{{ $domId }}" class="space-y-3">
    @if ($total === 0 && $filtered)
        <x-ui.no-results title="Nenhum item encontrado" form-id="watch-filter-form" :url="route('watch.index')" />
    @elseif ($total === 0)
        <x-ui.empty-state illustration="docs" title="Nada a acompanhar ainda"
            description="Os itens aparecem aqui depois que o iSol ler os cadernos." />
    @endif

    @if ($dismissed?->isNotEmpty())
        <div class="divide-y divide-line overflow-hidden rounded-card border border-line bg-surface shadow-card">
            @foreach ($dismissed as $item)
                <x-watch.row :item="$item" :filters="$filters" />
            @endforeach
        </div>
    @endif

    @foreach ($total === 0 ? [] : $groups as $group)
        @php($column = $group['column'])
        @continue($filtered && $group['count'] === 0)
        <details data-ak-watch-group="{{ $filtered ? '' : $column->value }}" @if ($filtered || $column->startsOpen()) open @endif
            class="group/column overflow-hidden rounded-card border border-line bg-surface shadow-card">
            <summary class="flex cursor-pointer list-none items-center gap-2.5 px-5 py-3.5 hover:bg-raised/40 [&::-webkit-details-marker]:hidden">
                <x-heroicon-o-chevron-right class="size-4 shrink-0 text-faint transition-transform group-open/column:rotate-90" />
                <h2 class="font-display text-base font-semibold text-ink">{{ $column->label() }}</h2>
                <span class="rounded-full bg-raised px-2 py-0.5 text-xs font-semibold tabular-nums text-muted">{{ $group['count'] }}</span>
                <span class="ml-1 truncate text-xs text-muted max-sm:hidden">{{ $column->hint() }}</span>
            </summary>

            <div class="divide-y divide-line border-t border-line">
                @forelse ($group['rows'] as $row)
                    @if ($row instanceof \App\Models\WatchItem)
                        <x-watch.row :item="$row" :filters="$filters" />
                    @else
                        @php($page = $row->first()->page)
                        <a href="#" data-ak-panel-open data-ak-panel-size="medium"
                            data-ak-panel-url="{{ route('watch.checklist', ['page' => $page, 'column' => $column, 'filter' => $filters]) }}"
                            class="flex items-start gap-3 px-5 py-3 no-underline hover:bg-raised/40">
                            <x-heroicon-o-list-bullet class="mt-0.5 size-4 shrink-0 text-faint" />
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-medium text-ink">{{ $row->count() }} perguntas em aberto</span>
                                <span class="mt-0.5 block truncate text-xs text-muted">{{ $page->notebook->name }} · {{ $page->title }}</span>
                            </span>
                        </a>
                    @endif
                @empty
                    <p class="px-5 py-4 text-sm text-muted">Nada aqui.</p>
                @endforelse
            </div>
        </details>
    @endforeach
</div>
