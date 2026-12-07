<?php

namespace App\Http\Requests\Watch;

/** "Ensinar o iSol", last step: the rule as the person left it, and what it takes off the board. */
class StoreWatchRuleRequest extends DraftWatchRuleRequest
{
    public function rules(): array
    {
        return [...WatchFilterRules::rules(), ...$this->scopeRules(),
            'text'    => ['required', 'string', 'min:10', 'max:400'],
            'shown'   => ['nullable', 'array', 'max:500'],
            'shown.*' => ['integer'],
            'items'   => ['nullable', 'array', 'max:500'],
            'items.*' => ['integer'],
        ];
    }

    public function messages(): array
    {
        return ['text.required' => 'Escreva a regra.', 'text.min' => 'Escreva a regra com um pouco mais de detalhe.'];
    }

    /** @return list<int> */
    public function ids(string $field): array
    {
        return array_map('intval', array_values($this->validated($field) ?? []));
    }
}
