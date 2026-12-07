@php
    $filterBind = json_encode(['formId' => 'watch-filter-form', 'url' => route('watch.index'), 'event' => 'change']);
    $activeClass = '!border-accent !bg-accent-soft !text-accent !font-semibold';
    $selects = [
        'kind'     => ['Tipo', collect(\App\Enums\WatchKind::cases())->mapWithKeys(fn ($kind) => [$kind->value => $kind->label()])],
        'missing'  => ['O que falta', \App\Http\Requests\Watch\WatchFilterRules::MISSING],
        'due'      => ['Prazo', \App\Http\Requests\Watch\WatchFilterRules::DUE],
        'owner'    => ['Responsável', $owners],
        'notebook' => ['Caderno', $notebooks],
        'label'    => ['Etiqueta', $labels],
        'state'    => ['Situação', ['dismissed' => 'Descartados']],
    ];
@endphp

<x-layouts.layout title="Acompanhamento">
    <x-ui.hero-panel compact class="mb-6">
        <x-ui.page-header eyebrow="Governança" title="Acompanhamento"
            description="O que pode prejudicar os sistemas se ninguém fizer: tarefas em aberto, vencimentos e rotinas. O iSol lê as páginas toda madrugada e cita o trecho de onde tirou cada item.">
            <x-slot:count><x-watch.results-count :filters="$filters" /></x-slot:count>
            <x-slot:actions>
                @if ($overdue > 0)
                    <x-forms.button href="{{ route('watch.index', ['filter' => ['due' => 'overdue']]) }}" variant="glass" class="!rounded-full !text-crit">
                        {{ $overdue }} {{ $overdue === 1 ? 'vencido' : 'vencidos' }}
                    </x-forms.button>
                @endif
                @if ($ownerless > 0)
                    <x-forms.button href="{{ route('watch.index', ['filter' => ['missing' => 'owner']]) }}" variant="glass" class="!rounded-full">
                        {{ $ownerless }} sem responsável
                    </x-forms.button>
                @endif
                @can('create', \App\Models\WatchItem::class)
                    <x-forms.button href="#" data-ak-panel-open data-ak-panel-url="{{ route('watch.create', ['filter' => $filters]) }}" class="!rounded-full">
                        <x-heroicon-o-plus class="size-4" /> Novo item
                    </x-forms.button>
                @endcan
            </x-slot:actions>
        </x-ui.page-header>
    </x-ui.hero-panel>

    <div class="flex flex-wrap items-start justify-between gap-x-4">
        <x-watch.tabs />

        <div role="group" aria-label="Visualização" class="mb-4 flex items-center rounded-field border border-line bg-canvas p-0.5">
            @foreach (['kanban' => ['Kanban', 'view-columns'], 'list' => ['Lista', 'list-bullet']] as $view => [$label, $icon])
                <x-forms.button type="button" variant="ghost" data-ak-watch-show="{{ $view }}" aria-pressed="false"
                    class="!rounded-[6px] !px-2.5 !py-1 !text-[12px] aria-pressed:!bg-white aria-pressed:!text-ink aria-pressed:!shadow-sm">
                    <x-dynamic-component :component="'heroicon-o-' . $icon" class="size-4" /> {{ $label }}
                </x-forms.button>
            @endforeach
        </div>
    </div>

    @if ($opened)
        {{-- Clicked by watch-board.js on arrival: the card a mail linked to. --}}
        <a href="#" hidden data-ak-watch-open data-ak-panel-open data-ak-panel-size="medium" data-ak-panel-url="{{ route('watch.show', $opened) }}">{{ $opened->title }}</a>
    @endif

    <x-ui.filter-bar form-id="watch-filter-form">
        <x-slot:search>
            <x-ui.filter-search id="watch-search" :url="route('watch.index')"
                placeholder="Buscar por tarefa, pessoa, caderno ou etiqueta" :value="$filters['search'] ?? null" />
        </x-slot:search>

        @foreach ($selects as $key => [$label, $options])
            @continue(count($options) === 0)
            <x-forms.select auto name="filter[{{ $key }}]" aria-label="{{ $label }}" data-ak-filters="{{ $filterBind }}"
                class="{{ filled($filters[$key] ?? null) ? $activeClass : '' }}">
                <option value="">{{ $label }}</option>
                @foreach ($options as $value => $option)
                    <option value="{{ $value }}" @selected((string) ($filters[$key] ?? '') === (string) $value)>{{ $option }}</option>
                @endforeach
            </x-forms.select>
        @endforeach

        <x-slot:footer>
            <x-watch.filter-chips :filters="$filters" />
        </x-slot:footer>
    </x-ui.filter-bar>

    {{-- The view is this attribute alone, outside the slot: every answer of the server
         serves both. The script runs before the columns are drawn, so a Kanban does
         not flash as a list. --}}
    <div data-ak-filters-dim data-ak-watch-view="list" class="transition-opacity data-[ak-watch-view=kanban]:overflow-x-auto data-[ak-watch-view=kanban]:pb-3">
        <script>
            (function (root) {
                var view = null
                try { view = localStorage.getItem('ak-watch-view') } catch (e) {}
                root.dataset.akWatchView = ['kanban', 'list'].includes(view) ? view : (window.innerWidth >= 1024 ? 'kanban' : 'list')
            })(document.currentScript.parentElement)
        </script>
        <x-watch.board :filters="$filters" />
    </div>
</x-layouts.layout>
