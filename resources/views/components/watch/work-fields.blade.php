@props(['item' => null])

{{-- Who, when and about what: the fields a new item and an existing one share. --}}
<x-forms.field label="Responsáveis">
    <x-forms.chips name="owners" :search-url="route('watch.owners')" placeholder="Buscar pessoa"
        :items="$item?->owners->map(fn ($person) => ['value' => $person->id, 'label' => $person->name])->all() ?? []" />
</x-forms.field>

@if ($item?->source_due_at === null)
    <x-forms.field label="Data" for="watch-due">
        <x-forms.input id="watch-due" type="date" name="due"
            :value="$item?->due_at?->timezone(config('app.display_timezone'))->format('Y-m-d')" />
    </x-forms.field>
@endif

<x-forms.field label="Etiquetas" hint="Digite e pressione Enter. Servem para filtrar e não mudam a coluna.">
    <x-forms.chips name="labels" placeholder="Projeto, área ou fornecedor" :items="$item?->labels->pluck('name')->all() ?? []" />
</x-forms.field>
