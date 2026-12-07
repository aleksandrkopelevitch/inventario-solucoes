{{-- App\View\Components\Watch\ItemPanel, the slot every action on an item answers with.
     The bodyless actions share one hidden form; what they choose travels in the URL. --}}
@php
    $to = fn (string $action, array $with = []) => route("watch.{$action}", ['item' => $item, 'filter' => $filters, ...$with]);
    $open = $item->isOpen();
    $url = $item->sourceUrl();
    $flag = $item->page_state->flag();
    $zone = config('app.display_timezone');
@endphp

<div id="{{ $domId }}" class="space-y-6 px-5 py-5">
    <form id="watch-item-action" class="hidden">@csrf</form>

    <div>
        <h3 class="font-display text-xl font-semibold leading-snug text-ink">{{ $item->title }}</h3>
        <div class="mt-2 flex flex-wrap items-center gap-1.5 text-xs">
            <span class="rounded-full bg-accent-soft px-2.5 py-1 font-semibold text-accent">{{ match (true) { $item->dismissed_reason === \App\Enums\WatchDismissal::OutOfScope => 'Fora do critério', $item->dismissed_at !== null => 'Descartado', default => $item->board_column->label() } }}</span>
            @if ($item->due_at)
                <span @class(['rounded-full px-2.5 py-1 font-semibold', 'bg-crit-soft text-crit' => $item->isOverdue(), 'bg-raised text-ink' => ! $item->isOverdue()])>
                    {{ $item->dueLabel() }}{{ $item->dueDistance() ? ' · ' . $item->dueDistance() : '' }}
                </span>
            @endif
            @if ($item->periodLabel())
                <span class="rounded-full bg-raised px-2.5 py-1 font-medium text-body">{{ $item->periodLabel() }}</span>
            @endif
            @if ($item->statement !== \App\Enums\WatchStatement::Fact)
                <span class="rounded-full bg-raised px-2.5 py-1 font-medium text-body">{{ $item->statement->label() }}</span>
            @endif
            @foreach ($item->missing() as $missing)
                <span class="rounded-full bg-hot-soft px-2.5 py-1 font-medium text-hot">{{ $missing }}</span>
            @endforeach
            @if ($item->confirmed_at)
                <span class="inline-flex items-center gap-1 rounded-full bg-raised px-2.5 py-1 font-medium text-body"><x-heroicon-o-check class="size-3.5" /> Confirmado</span>
            @endif
        </div>
    </div>

    @if ($item->risk)
        <p class="text-sm text-body"><span class="font-semibold text-ink">Avaliação do iSol:</span> {{ $item->risk->label() }}.</p>
    @endif

    @if ($flag && $item->dismissed_at === null)
        <p class="rounded-field border border-hot-line bg-hot-soft px-3.5 py-2.5 text-sm text-body">
            <span class="font-semibold text-hot">{{ $flag }}.</span>
            {{ match ($item->page_state) {
                \App\Enums\WatchPageState::Vanished  => 'O trecho citado não existe mais. Conclua ou descarte o item, se ele não vale mais.',
                \App\Enums\WatchPageState::StillOpen => 'Não precisa fazer nada aqui: o item continua concluído. Quando puder, registre a resposta ou a conclusão na página, para quem for ler. O aviso some na leitura seguinte.',
                default                               => 'Falta concluir na outra página, ou conclua aqui pelas duas.',
            } }}
            @if ($canEdit && $item->page)
                <a href="{{ route('notebooks.pages.edit', [$item->page->notebook, $item->page]) }}" target="_blank" rel="noopener" class="whitespace-nowrap text-accent hover:underline">Editar a página</a>
            @endif
        </p>
    @endif

    @if ($item->joinedTo)
        <p class="rounded-field bg-raised/60 px-3.5 py-2.5 text-sm text-body">Este item foi juntado a "{{ $item->joinedTo->title }}".</p>
    @endif

    @if ($canEdit && $stale)
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-field bg-raised/60 px-3.5 py-2.5 text-sm text-body">
            <span>Possivelmente antigo: está fora do painel.</span>
            <x-forms.button variant="glass" class="!px-3 !py-1.5 !text-xs" data-ak-ajax="watch-item-action" data-ak-action="{{ $to('keep') }}">Ainda vale</x-forms.button>
        </div>
    @endif

    @if ($item->heldBy)
        <p class="rounded-field bg-raised/60 px-3.5 py-2.5 text-sm text-body">Fora do painel pela regra "{{ $item->heldBy->text }}" ({{ $item->heldBy->reach() }}).</p>
    @endif

    @if ($teachable)
        <x-watch.teach :item="$item" :filters="$filters" />
    @endif

    @if ($canEdit && $item->dismissed_at)
        <x-forms.button variant="glass" data-ak-ajax="watch-item-action" data-ak-action="{{ $to('restore') }}">{{ $item->heldBy ? 'Isto é para acompanhar' : 'Trazer de volta ao painel' }}</x-forms.button>
    @elseif ($canEdit && ! $item->joinedTo)
        <div>
            <p class="mb-2 text-xs font-semibold text-muted">Mover para</p>
            <div class="flex flex-wrap gap-1.5">
                @foreach ($columns as $column)
                    @continue($column === $item->board_column)
                    <x-forms.button variant="glass" class="!px-3 !py-1.5 !text-xs" data-ak-ajax="watch-item-action" data-ak-action="{{ $to('move', ['column' => $column->value]) }}">
                        {{ $column->label() }}
                    </x-forms.button>
                @endforeach
            </div>
        </div>
    @endif

    @if ($item->evidence)
        <section>
            <h4 class="mb-2 text-xs font-semibold text-muted">{{ $item->kind === \App\Enums\WatchKind::ExposedCredential ? 'Onde está' : 'O que a página diz' }}</h4>
            <blockquote class="whitespace-pre-line break-words rounded-field border-l-2 border-accent-line bg-raised/40 px-3.5 py-2.5 text-sm text-body">{{ $item->evidence }}</blockquote>
            @if ($item->page)
                <p class="mt-2 text-xs text-muted">
                    {{ $item->page->notebook->name }} ·
                    <a href="{{ $url }}" target="_blank" rel="noopener" class="text-accent hover:underline">{{ $item->page->title }}{{ $item->section && $item->section !== $item->page->title ? ' › ' . $item->section : '' }}</a>
                </p>
            @endif
            @if ($item->source_owner || $item->source_status)
                <p class="mt-1 text-xs text-muted">
                    {{ collect([$item->source_owner ? "Responsável na página: {$item->source_owner}" : null, $item->source_status ? "Status na página: {$item->source_status}" : null])->filter()->join(' · ') }}
                </p>
            @endif
            @if ($item->source_note)
                <p class="mt-1 text-xs text-muted">{{ $item->source_note }}</p>
            @endif
        </section>
    @endif

    @foreach ($item->joined as $twin)
        <section>
            <h4 class="mb-2 text-xs font-semibold text-muted">Também em {{ $twin->page ? $twin->page->notebook->name . ' · ' . $twin->page->title : 'outro item' }}</h4>
            <blockquote class="whitespace-pre-line break-words rounded-field border-l-2 border-accent-line bg-raised/40 px-3.5 py-2.5 text-sm text-body">{{ $twin->evidence ?? $twin->title }}</blockquote>
            <p class="mt-2 flex gap-4 text-xs">
                @if ($twin->sourceUrl())
                    <a href="{{ $twin->sourceUrl() }}" target="_blank" rel="noopener" class="text-accent hover:underline">Abrir a página</a>
                @endif
                @if ($canEdit)
                    <button class="text-accent hover:underline" data-ak-ajax="watch-item-action" data-ak-action="{{ route('watch.separate', ['item' => $twin, 'filter' => $filters]) }}">Separar</button>
                @endif
            </p>
        </section>
    @endforeach

    @foreach (['Se não for feito' => $item->impact, 'O que fazer' => $item->instructions, 'Quem acionar' => $item->contacts] as $heading => $quotes)
        @if (filled($quotes))
            <section>
                <h4 class="mb-2 text-xs font-semibold text-muted">{{ $heading }}</h4>
                <ul class="space-y-1.5 text-sm text-body">
                    @foreach ($quotes as $quote)
                        <li class="whitespace-pre-line break-words">{{ $quote }}</li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endforeach

    @if ($ownerless->isNotEmpty())
        <section>
            <h4 class="mb-2 text-xs font-semibold text-muted">Soluções</h4>
            <ul class="columns-1 gap-6 text-sm sm:columns-2">
                @foreach ($ownerless as $solution)
                    <li class="truncate py-0.5"><a href="{{ route('solutions.show', $solution) }}" target="_blank" rel="noopener" class="text-accent hover:underline">{{ $solution->name }}</a></li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($canEdit && $open && ! $item->joinedTo)
        <form id="watch-item-form" class="space-y-4 border-t border-line pt-5">
            @csrf
            @method('PATCH')
            <x-watch.work-fields :item="$item" />
            @if ($item->source_due_at)
                <p class="text-xs text-muted">A data vem da página. Para mudá-la, altere a página.</p>
            @endif
            <div class="flex flex-wrap gap-2">
                <x-forms.button data-ak-ajax="watch-item-form" data-ak-action="{{ $to('update') }}">Salvar</x-forms.button>
                @unless ($item->confirmed_at)
                    <x-forms.button type="button" variant="glass" data-ak-ajax="watch-item-action" data-ak-action="{{ $to('confirm') }}" title="O iSol leu a página corretamente">Confirmar item</x-forms.button>
                @endunless
            </div>
        </form>

        @if ($similar->isNotEmpty())
            <section>
                <h4 class="mb-2 text-xs font-semibold text-muted">Pode ser o mesmo trabalho</h4>
                <ul class="divide-y divide-line rounded-field border border-line">
                    @foreach ($similar as $other)
                        <li class="flex items-center justify-between gap-3 px-3.5 py-2.5">
                            <span class="min-w-0">
                                <span class="block text-sm text-ink">{{ $other->title }}</span>
                                @if ($other->page)
                                    <span class="block truncate text-xs text-muted">{{ $other->page->notebook->name }} · {{ $other->page->title }}</span>
                                @endif
                            </span>
                            <x-forms.button variant="glass" class="shrink-0 !px-3 !py-1.5 !text-xs" data-ak-ajax="watch-item-action" data-ak-action="{{ $to('join', ['other' => $other->id]) }}">Juntar</x-forms.button>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <details class="rounded-field border border-line">
            <summary class="cursor-pointer px-3.5 py-2.5 text-sm font-medium text-body">Descartar</summary>
            <form id="watch-dismiss-form" class="space-y-3 border-t border-line px-3.5 py-3.5">
                @csrf
                <x-forms.field label="Motivo" for="watch-reason">
                    <x-forms.select id="watch-reason" name="reason">
                        @foreach ($dismissals as $reason)
                            <option value="{{ $reason->value }}">{{ $reason->label() }}</option>
                        @endforeach
                    </x-forms.select>
                </x-forms.field>
                <x-forms.field label="Observação (opcional)" for="watch-note">
                    <x-forms.input id="watch-note" name="note" maxlength="500" />
                </x-forms.field>
                <x-forms.button variant="glass" data-ak-ajax="watch-dismiss-form" data-ak-action="{{ $to('dismiss') }}">Descartar item</x-forms.button>
            </form>
        </details>
    @endif

    <section class="border-t border-line pt-5">
        <h4 class="mb-3 text-xs font-semibold text-muted">Histórico</h4>
        @if ($canEdit)
            <form id="watch-comment-form" class="mb-4 space-y-2">
                @csrf
                <x-forms.textarea name="comment" rows="2" maxlength="2000" aria-label="Comentário" placeholder="Escreva um comentário" />
                <x-forms.button variant="glass" class="!px-3 !py-1.5 !text-xs" data-ak-ajax="watch-comment-form" data-ak-action="{{ $to('comment') }}">Comentar</x-forms.button>
            </form>
        @endif
        <ol class="space-y-3">
            @foreach ($item->events as $event)
                <li class="text-sm">
                    <p @class(['whitespace-pre-line break-words', 'rounded-field bg-raised/50 px-3 py-2 text-ink' => $event->type === \App\Enums\WatchEventType::Comment, 'text-body' => $event->type !== \App\Enums\WatchEventType::Comment])>{{ $event->text }}</p>
                    <p class="mt-0.5 text-xs text-muted">{{ $event->user?->name ?? 'iSol' }} · {{ $event->created_at->timezone($zone)->format('d/m/Y H:i') }}</p>
                </li>
            @endforeach
        </ol>
    </section>
</div>
