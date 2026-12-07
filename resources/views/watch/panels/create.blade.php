<x-ui.panel-header title="Novo item" />

<form id="watch-create-form" class="flex flex-1 flex-col overflow-hidden">
    @csrf
    <div class="flex-1 space-y-4 overflow-y-auto px-5 py-4">
        <p class="text-xs text-muted">Para o que não está em nenhum caderno. O que está numa página, o iSol encontra sozinho.</p>

        <x-forms.field label="O que precisa ser feito" for="watch-title" required>
            <x-forms.input id="watch-title" name="title" maxlength="160" required />
        </x-forms.field>

        <x-forms.field label="Tipo" for="watch-kind">
            <x-forms.select id="watch-kind" name="kind">
                @foreach ($kinds as $kind)
                    <option value="{{ $kind->value }}">{{ $kind->label() }}</option>
                @endforeach
            </x-forms.select>
        </x-forms.field>

        <x-watch.work-fields />

        <x-forms.field label="O que fazer" for="watch-instructions">
            <x-forms.textarea id="watch-instructions" name="instructions" rows="3" maxlength="2000" />
        </x-forms.field>
    </div>

    <div class="border-t border-line px-5 py-4">
        <x-forms.button data-ak-ajax="watch-create-form" data-ak-action="{{ route('watch.store', ['filter' => $filters]) }}" class="w-full">Criar</x-forms.button>
    </div>
</form>
