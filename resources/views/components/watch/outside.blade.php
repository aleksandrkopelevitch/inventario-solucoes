{{-- App\View\Components\Watch\Outside. --}}
<div id="{{ $domId }}" class="space-y-8">
    <form id="watch-outside-action" class="hidden">@csrf</form>

    @if ($review->isNotEmpty())
        @php($count = $review->sum(fn ($items) => $items->count()))
        <section aria-labelledby="watch-outside-review">
            <h2 id="watch-outside-review" class="font-display text-lg font-semibold text-ink">Ainda no painel ({{ $count }})</h2>
            <p class="mt-1 max-w-3xl text-sm text-body">Para o iSol, estes itens não ameaçam um sistema em uso. Nenhum sai sem a sua resposta. Desmarque os que devem continuar no painel.</p>

            <form id="watch-outside-form" class="mt-4 space-y-3">
                @csrf
                @foreach ($review as $items)
                    <div class="overflow-hidden rounded-card border border-line bg-surface shadow-card">
                        <x-watch.outside-page :item="$items->first()" />
                        <ul class="divide-y divide-line">
                            @foreach ($items as $item)
                                <li class="flex items-start gap-3 px-5 py-2.5">
                                    @if ($canEdit)
                                        <input type="hidden" name="shown[]" value="{{ $item->id }}">
                                        <div class="pt-0.5"><x-forms.checkbox name="items[]" :value="$item->id" id="watch-outside-{{ $item->id }}" aria-label="Tirar do painel: {{ $item->title }}" checked /></div>
                                    @endif
                                    <x-watch.outside-item :item="$item" />
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach

                @if ($canEdit)
                    <div class="sticky bottom-3 flex flex-wrap items-center gap-3 rounded-card border border-line bg-surface px-5 py-3 shadow-card">
                        <x-forms.button data-ak-ajax="watch-outside-form" data-ak-action="{{ route('watch.outside.review') }}">Tirar os marcados do painel</x-forms.button>
                        <p class="text-xs text-muted">Os desmarcados ficam no painel, como confirmados.</p>
                    </div>
                @endif
            </form>
        </section>
    @endif

    @if ($out->isNotEmpty())
        <section aria-labelledby="watch-outside-out">
            <h2 id="watch-outside-out" class="font-display text-lg font-semibold text-ink">Fora do painel ({{ $out->sum(fn ($items) => $items->count()) }})</h2>
            <p class="mt-1 max-w-3xl text-sm text-body">Quando a página muda, o iSol lê de novo. Se um destes passar a ameaçar um sistema em uso, ele volta ao painel sozinho.</p>

            <div class="mt-4 space-y-3">
                @foreach ($out as $items)
                    <div class="overflow-hidden rounded-card border border-line bg-surface shadow-card">
                        <x-watch.outside-page :item="$items->first()" />
                        <ul class="divide-y divide-line">
                            @foreach ($items as $item)
                                <li class="flex items-start justify-between gap-3 px-5 py-2.5">
                                    <x-watch.outside-item :item="$item" />
                                    @if ($canEdit)
                                        <x-forms.button variant="glass" class="shrink-0 !px-3 !py-1.5 !text-xs" data-ak-ajax="watch-outside-action" data-ak-action="{{ route('watch.restore', $item) }}">Trazer para o painel</x-forms.button>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @if ($review->isEmpty() && $out->isEmpty())
        <x-ui.empty-state illustration="docs" title="Nada fora do critério" />
    @endif
</div>
