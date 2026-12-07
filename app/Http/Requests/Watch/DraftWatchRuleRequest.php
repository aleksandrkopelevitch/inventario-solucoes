<?php

namespace App\Http\Requests\Watch;

use App\Enums\WatchDismissal;
use App\Enums\WatchOrigin;
use App\Enums\WatchRuleScope;
use App\Models\WatchItem;
use App\Models\WatchRule;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** "Ensinar o iSol", first step: why the item is not one, and how far that holds. */
class DraftWatchRuleRequest extends WatchActionRequest
{
    public function rules(): array
    {
        return [...parent::rules(), ...$this->scopeRules(),
            'why' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }

    /** @return array<string, array<int, mixed>> */
    protected function scopeRules(): array
    {
        return ['scope' => ['required', Rule::enum(WatchRuleScope::class), function (string $attribute, mixed $value, Closure $fail): void {
            $scope = WatchRuleScope::tryFrom((string) $value);

            if ($scope !== null && ! $this->user()->can('create', [WatchRule::class, $scope])) {
                $fail('Só administradores ensinam uma regra para toda a documentação.');
            }
        }]];
    }

    public function messages(): array
    {
        return [
            'why.required' => 'Explique por que o iSol não deve acompanhar isto.',
            'why.min'      => 'Explique com um pouco mais de detalhe.',
        ];
    }

    /** Only this reason says iSol should not have brought the item, and only a page can teach it. */
    public function after(): array
    {
        return [function (Validator $validator): void {
            /** @var WatchItem $item */
            $item = $this->route('item');

            if ($item->dismissed_reason !== WatchDismissal::NotATask || $item->origin !== WatchOrigin::Extracted || $item->page === null) {
                $validator->errors()->add('item', 'Só dá para ensinar a partir de um item descartado como "Não é para o iSol acompanhar".');
            }
        }];
    }

    public function scope(): WatchRuleScope
    {
        return WatchRuleScope::from($this->validated('scope'));
    }
}
