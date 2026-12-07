{{-- App\View\Components\Watch\Board. Each column is a disclosure: the ones of the
     work itself start open, and watch-board.js remembers what a person opened or
     closed. With a filter on, everything found is in sight.
     `kanban:` draws the same columns side by side, a closed one as a narrow strip. --}}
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

    @if ($total > 0 && $dismissed === null)
        <div data-ak-watch-columns class="space-y-3 kanban:flex kanban:gap-3 kanban:space-y-0">
            @foreach ($groups as $group)
                @php
                    $column = $group['column'];
                    $empty = $group['count'] === 0;
                @endphp
                {{-- An empty column is noise in a filtered list, and still a place to drop on in the Kanban. --}}
                <details data-ak-watch-column="{{ $column->value }}" data-ak-watch-group="{{ $filtered ? '' : $column->value }}"
                    @if ($filtered ? ! $empty : $column->startsOpen()) open @endif
                    @class([
                        'group/column overflow-hidden rounded-card border border-line bg-surface shadow-card data-over:border-accent data-over:ring-1 data-over:ring-accent',
                        'kanban:w-12 kanban:shrink-0 kanban:bg-canvas kanban:open:w-auto kanban:open:min-w-64 kanban:open:flex-1 kanban:open:shrink',
                        'hidden kanban:block' => $filtered && $empty,
                    ])>
                    <summary title="{{ $column->hint() }}"
                        class="flex cursor-pointer list-none items-center gap-2.5 px-5 py-3.5 hover:bg-raised/40 [&::-webkit-details-marker]:hidden kanban:min-h-80 kanban:px-3.5 kanban:[writing-mode:vertical-rl] kanban:group-open/column:min-h-0 kanban:group-open/column:[writing-mode:horizontal-tb]">
                        <x-heroicon-o-chevron-right class="size-4 shrink-0 text-faint transition-transform group-open/column:rotate-90" />
                        <h2 class="truncate font-display text-base font-semibold text-ink kanban:text-sm">{{ $column->label() }}</h2>
                        <span class="rounded-full bg-raised px-2 py-0.5 text-xs font-semibold tabular-nums text-muted kanban:[writing-mode:horizontal-tb]">{{ $group['count'] }}</span>
                        <span class="ml-1 truncate text-xs text-muted max-sm:hidden kanban:hidden">{{ $column->hint() }}</span>
                    </summary>

                    <div data-ak-watch-cards class="divide-y divide-line border-t border-line kanban:max-h-[72dvh] kanban:min-h-68 kanban:space-y-2 kanban:divide-y-0 kanban:overflow-y-auto kanban:p-2">
                        @forelse ($group['rows'] as $row)
                            @if ($row instanceof \App\Models\WatchItem)
                                <x-watch.row :item="$row" :filters="$filters" :draggable="$canEdit" />
                            @else
                                <x-watch.questions-row :questions="$row" :column="$column" :filters="$filters" :draggable="$canEdit" />
                            @endif
                        @empty
                            <p class="px-5 py-4 text-sm text-muted kanban:px-2 kanban:py-3">Nada aqui.</p>
                        @endforelse
                    </div>
                </details>
            @endforeach
        </div>
    @endif
</div>
