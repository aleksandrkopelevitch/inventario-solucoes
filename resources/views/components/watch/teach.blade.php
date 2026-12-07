{{-- App\View\Components\Watch\Teach. --}}
<section id="{{ $domId }}" class="rounded-field border border-accent-line bg-accent-soft/40 px-4 py-4">
    <h4 class="text-sm font-semibold text-ink">Ensinar o iSol</h4>

    @if ($rule)
        <p class="mt-1.5 break-words text-sm text-body">{{ $rule->text }}</p>
        <p class="mt-1 text-xs text-muted">{{ $rule->reach() }} · <a href="{{ route('watch.rules') }}" class="text-accent hover:underline">Ver as regras</a></p>
    @elseif ($draft === null)
        <p class="mt-1 text-sm text-body">Explique o motivo, e textos parecidos deixam de virar item.</p>
        <form id="watch-teach-form" class="mt-3 space-y-3">
            @csrf
            <x-forms.field label="Por que o iSol não deve acompanhar isto?" for="watch-why">
                <x-forms.textarea id="watch-why" name="why" rows="2" maxlength="500" placeholder="Ex.: é o status de um chamado do fornecedor, não uma pendência nossa">{{ $item->dismissed_note }}</x-forms.textarea>
            </x-forms.field>
            <x-forms.field label="Vale para" for="watch-scope">
                <x-forms.select id="watch-scope" name="scope">
                    @foreach ($scopes as $scope)
                        <option value="{{ $scope->value }}" @selected($scope === \App\Enums\WatchRuleScope::Notebook)>{{ $scope->label() }}</option>
                    @endforeach
                </x-forms.select>
            </x-forms.field>
            <x-forms.button data-ak-ajax="watch-teach-form" data-ak-action="{{ route('watch.rules.draft', ['item' => $item, 'filter' => $filters]) }}">Montar a regra</x-forms.button>
            <p class="text-xs text-muted">Nada muda ainda: você vê a regra e o efeito dela antes de salvar.</p>
        </form>
    @else
        <form id="watch-teach-form" class="mt-3 space-y-3">
            @csrf
            <input type="hidden" name="scope" value="{{ $draft['scope']->value }}">
            <x-forms.field label="Regra ({{ mb_strtolower($draft['scope']->label()) }})" for="watch-rule-text">
                <x-forms.textarea id="watch-rule-text" name="text" rows="3" maxlength="400">{{ $draft['text'] }}</x-forms.textarea>
            </x-forms.field>

            @if ($draft['items']->isEmpty())
                <p class="text-sm text-body">Nenhum outro item do painel se encaixa nela.</p>
            @else
                <div>
                    <p class="mb-2 text-sm text-body">Esta regra também tira do painel {{ $draft['items']->count() === 1 ? 'este item' : 'estes ' . $draft['items']->count() . ' itens' }}. Desmarque o que deve continuar:</p>
                    <ul class="divide-y divide-line rounded-field border border-line bg-surface">
                        @foreach ($draft['items'] as $other)
                            <li class="flex items-start gap-3 px-3.5 py-2.5">
                                <input type="hidden" name="shown[]" value="{{ $other->id }}">
                                <div class="pt-0.5"><x-forms.checkbox name="items[]" :value="$other->id" id="watch-rule-item-{{ $other->id }}" checked /></div>
                                <label for="watch-rule-item-{{ $other->id }}" class="min-w-0 flex-1 cursor-pointer">
                                    <span class="block text-sm text-ink">{{ $other->title }}</span>
                                    <span class="block truncate text-xs text-muted">{{ $other->page->notebook->name }} · {{ $other->page->title }}</span>
                                </label>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <x-forms.button data-ak-ajax="watch-teach-form" data-ak-action="{{ route('watch.rules.store', ['item' => $item, 'filter' => $filters]) }}">Salvar regra</x-forms.button>
        </form>
    @endif
</section>
