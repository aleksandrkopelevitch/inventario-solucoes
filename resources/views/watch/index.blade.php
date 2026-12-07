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
            description="O que os cadernos deixam por fazer: tarefas em aberto, vencimentos e rotinas. O iSol lê as páginas toda madrugada e cita o trecho de onde tirou cada item.">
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

    <x-watch.tabs />

    @if ($opened)
        {{-- Clicked by watch-groups.js on arrival: the card a mail linked to. --}}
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

    <div data-ak-filters-dim class="transition-opacity">
        <x-watch.board :filters="$filters" />
    </div>
</x-layouts.layout>
