{{-- App\View\Components\Watch\StalePages. --}}
<div id="{{ $domId }}" class="space-y-3">
    <form id="watch-stale-action" class="hidden">@csrf</form>

    @forelse ($pages as $items)
        @php($page = $items->first()->page)
        <section class="overflow-hidden rounded-card border border-line bg-surface shadow-card">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-3.5">
                <div class="min-w-0">
                    <h2 class="text-sm font-semibold text-ink"><a href="{{ $items->first()->sourceUrl() }}" target="_blank" rel="noopener" class="hover:underline">{{ $page->title }}</a></h2>
                    <p class="mt-0.5 text-xs text-muted">
                        {{ $page->notebook->name }}
                        @if ($items->first()->page_retired)
                            · página marcada como inativa
                        @elseif ($items->first()->page_newest_at)
                            · data mais recente na página: {{ $items->first()->page_newest_at->timezone(config('app.display_timezone'))->format('d/m/Y') }}
                        @endif
                    </p>
                </div>
                @if ($canEdit)
                    <div class="flex gap-1.5">
                        <x-forms.button variant="glass" class="!px-3 !py-1.5 !text-xs" data-ak-ajax="watch-stale-action" data-ak-action="{{ route('watch.stale.page', ['page' => $page, 'keep' => 1]) }}">Ainda valem</x-forms.button>
                        <x-forms.button variant="glass" class="!px-3 !py-1.5 !text-xs" data-ak-ajax="watch-stale-action" data-ak-action="{{ route('watch.stale.page', ['page' => $page, 'keep' => 0]) }}"
                            data-ak-confirm="Descartar {{ $items->count() === 1 ? 'o item' : 'os ' . $items->count() . ' itens' }} desta página?">Não valem mais</x-forms.button>
                    </div>
                @endif
            </div>
            <ul class="divide-y divide-line">
                @foreach ($items as $item)
                    <li>
                        <a href="#" data-ak-panel-open data-ak-panel-size="medium" data-ak-panel-url="{{ route('watch.show', $item) }}"
                            class="flex items-center justify-between gap-3 px-5 py-2.5 text-sm text-ink no-underline hover:bg-raised/40">
                            <span class="min-w-0">{{ $item->title }}</span>
                            @if ($item->due_at)
                                <span class="shrink-0 text-xs text-muted">{{ $item->dueLabel() }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @empty
        <x-ui.empty-state illustration="docs" title="Nada antigo para revisar" />
    @endforelse
</div>
