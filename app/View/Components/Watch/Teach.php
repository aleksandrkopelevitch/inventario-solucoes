<?php

namespace App\View\Components\Watch;

use App\Enums\WatchRuleScope;
use App\Models\WatchItem;
use App\Models\WatchRule;
use App\View\Components\Concerns\Renderable;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/** "Ensinar o iSol", inside the panel of an item dismissed as "Não é para o iSol acompanhar": why, then the rule, then done. */
class Teach extends Component
{
    use Renderable;

    public const DOM_ID = 'watch-teach-slot';

    /**
     * @param  array<string, string>  $filters
     * @param  ?array<string, mixed>  $draft  `text`, `items` and `scope`, once the model answered
     */
    public function __construct(public readonly WatchItem $item, public readonly array $filters = [], public readonly ?array $draft = null) {}

    /**
     * @param  array<string, string>  $filters
     * @param  array<string, mixed>  $draft
     */
    public static function slot(WatchItem $item, array $filters, array $draft): array
    {
        return (new static($item, $filters, $draft))->toSlot(self::DOM_ID);
    }

    public function render(): View
    {
        return view('components.watch.teach', [
            'domId'  => self::DOM_ID,
            'rule'   => WatchRule::query()->active()->where('source_item_id', $this->item->getKey())->latest('id')->first(),
            'scopes' => array_filter(WatchRuleScope::cases(), fn (WatchRuleScope $scope): bool => auth()->user()?->can('create', [WatchRule::class, $scope]) ?? false),
        ]);
    }
}
