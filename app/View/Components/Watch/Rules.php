<?php

namespace App\View\Components\Watch;

use App\Models\WatchRule;
use App\View\Components\Concerns\Renderable;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/** What iSol was taught, and what each rule is keeping off the board. */
class Rules extends Component
{
    use Renderable;

    public const DOM_ID = 'watch-rules-slot';

    public static function slot(): array
    {
        return (new static)->toSlot(self::DOM_ID);
    }

    public function render(): View
    {
        return view('components.watch.rules', [
            'domId' => self::DOM_ID,
            'rules' => WatchRule::query()->with(['notebook', 'page', 'author', 'held.page.notebook'])->latest('id')->get()->sortBy(fn (WatchRule $rule): bool => $rule->disabled_at !== null),
        ]);
    }
}
