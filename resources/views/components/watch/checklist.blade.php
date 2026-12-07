{{-- App\View\Components\Watch\Checklist. Ticking chooses; the buttons say what happens to the ticked ones. --}}
<form id="{{ $domId }}" class="space-y-5 px-5 py-5">
    @csrf
    <div>
        <h3 class="font-display text-xl font-semibold leading-snug text-ink">{{ $page->title }}</h3>
        <p class="mt-1 text-xs text-muted">{{ $page->notebook->name }} · {{ $column->label() }}</p>
    </div>

    <ul class="divide-y divide-line rounded-field border border-line">
        @forelse ($items as $item)
            <li class="flex items-start gap-3 px-3.5 py-3">
                @if ($canEdit)
                    <div class="pt-0.5"><x-forms.checkbox name="items[]" :value="$item->id" id="watch-question-{{ $item->id }}" /></div>
                @endif
                <label for="watch-question-{{ $item->id }}" class="min-w-0 flex-1 cursor-pointer text-sm text-ink">{{ $item->title }}</label>
                <a href="#" data-ak-panel-open data-ak-panel-size="medium" data-ak-panel-url="{{ route('watch.show', ['item' => $item, 'filter' => $filters]) }}"
                    class="shrink-0 text-xs text-accent hover:underline">Abrir</a>
            </li>
        @empty
            <li class="px-3.5 py-4 text-sm text-muted">Nenhuma pergunta em aberto nesta coluna.</li>
        @endforelse
    </ul>

    @if ($canEdit && $items->isNotEmpty())
        <div>
            <p class="mb-2 text-xs font-semibold text-muted">Mover as marcadas para</p>
            <div class="flex flex-wrap gap-1.5">
                @foreach ($columns as $target)
                    <x-forms.button variant="glass" class="!px-3 !py-1.5 !text-xs" data-ak-ajax="{{ $domId }}"
                        data-ak-action="{{ route('watch.move-selection', ['column' => $target->value, 'filter' => $filters]) }}">{{ $target->label() }}</x-forms.button>
                @endforeach
            </div>
        </div>
        <p class="text-xs text-muted">Para dar responsável ou data a uma pergunta, abra-a: ela passa a ser um item próprio no painel.</p>
    @endif
</form>
