{{-- App\View\Components\Watch\Rules. --}}
<div id="{{ $domId }}" class="space-y-3">
    <form id="watch-rule-action" class="hidden">@csrf</form>
    <form id="watch-rule-off" class="hidden">@csrf @method('DELETE')</form>

    @forelse ($rules as $rule)
        <section @class(['rounded-card border border-line bg-surface px-5 py-4 shadow-card', 'opacity-60' => $rule->disabled_at])>
            <div class="flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <p class="break-words text-sm font-medium text-ink">{{ $rule->text }}</p>
                    <p class="mt-1 text-xs text-muted">
                        {{ $rule->reach() }} · {{ $rule->kind->label() }} · {{ $rule->author?->name ?? 'Conta removida' }}, {{ $rule->created_at->timezone(config('app.display_timezone'))->format('d/m/Y') }}{{ $rule->disabled_at ? ' · Desligada' : '' }}
                    </p>
                </div>
                @if (! $rule->disabled_at && auth()->user()?->can('delete', $rule))
                    <x-forms.button variant="glass" class="shrink-0 !px-3 !py-1.5 !text-xs" data-ak-ajax="watch-rule-off" data-ak-action="{{ route('watch.rules.destroy', $rule) }}">Desligar</x-forms.button>
                @endif
            </div>

            @if ($rule->held->isNotEmpty())
                <details class="mt-3 rounded-field border border-line">
                    <summary class="cursor-pointer px-3.5 py-2 text-xs font-medium text-body">{{ $rule->held->count() }} {{ $rule->held->count() === 1 ? 'item fora do painel' : 'itens fora do painel' }}</summary>
                    <ul class="divide-y divide-line border-t border-line">
                        @foreach ($rule->held as $item)
                            <li class="flex items-center justify-between gap-3 px-3.5 py-2.5">
                                <a href="#" data-ak-panel-open data-ak-panel-size="medium" data-ak-panel-url="{{ route('watch.show', $item) }}" class="min-w-0 no-underline">
                                    <span class="block text-sm text-ink">{{ $item->title }}</span>
                                    <span class="block truncate text-xs text-muted">{{ $item->page ? $item->page->notebook->name . ' · ' . $item->page->title : 'Página removida' }}</span>
                                </a>
                                @can('update', $item)
                                    <x-forms.button variant="glass" class="shrink-0 !px-3 !py-1.5 !text-xs" data-ak-ajax="watch-rule-action" data-ak-action="{{ route('watch.restore', $item) }}">Isto é para acompanhar</x-forms.button>
                                @endcan
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </section>
    @empty
        <x-ui.empty-state illustration="docs" title="Nenhuma regra ainda"
            description="Descarte um item como &quot;Não é para o iSol acompanhar&quot; e use &quot;Ensinar o iSol&quot; para explicar por quê." />
    @endforelse
</div>
