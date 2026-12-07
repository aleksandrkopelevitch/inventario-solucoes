<?php

namespace App\Http\Requests\Watch;

use App\Enums\WatchColumn;
use App\Models\WatchItem;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** One item, from its panel or dragged, or several questions of a page. */
class MoveWatchItemsRequest extends WatchActionRequest
{
    public function rules(): array
    {
        return [...parent::rules(),
            'column' => ['required', Rule::enum(WatchColumn::class)],
            // Dragged: the card it was dropped on top of, or empty for the end.
            'before'  => ['nullable', 'integer'],
            'items'   => [Rule::requiredIf($this->route('item') === null), 'array', 'max:200'],
            'items.*' => ['integer', 'exists:watch_items,id'],
        ];
    }

    public function messages(): array
    {
        return ['items.required' => 'Marque ao menos um item.'];
    }

    /** "Em andamento" means somebody is on it, so there has to be a somebody (spec §8.1). */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty()
                && $this->enum('column', WatchColumn::class) === WatchColumn::InProgress
                && WatchItem::query()->whereKey($this->route('item')?->getKey() ?? $this->input('items'))->doesntHave('owners')->exists()) {
                $validator->errors()->add('column', 'Escolha e salve um responsável antes de mover para Em andamento.');
            }
        }];
    }

    /** A move from the panel says nothing about the order. */
    public function isPlaced(): bool
    {
        return $this->has('before');
    }

    public function before(): ?int
    {
        return $this->filled('before') ? $this->integer('before') : null;
    }

    public function column(): WatchColumn
    {
        return WatchColumn::from($this->validated('column'));
    }

    /** @return Collection<int, WatchItem> */
    public function items(): Collection
    {
        return $this->route('item') instanceof WatchItem
            ? collect([$this->route('item')])
            : WatchItem::query()->open()->with('page.notebook')->whereKey($this->validated('items'))->get();
    }
}
