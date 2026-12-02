<?php

namespace App\View\Components\SplitFiscal;

use App\Models\PublicLink;
use App\View\Components\Concerns\Renderable;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * "Compartilhar" on the Split Fiscal dashboard (admin only): generates, copies
 * and revokes its magic link, with the same `x-ui.public-link` control as the
 * spreadsheet and a caderno.
 */
class SharePanel extends Component
{
    use Renderable;

    public const DOM_ID = 'split-fiscal-share-slot';

    public static function slot(): array
    {
        return (new static)->toSlot(self::DOM_ID);
    }

    public function render(): View
    {
        $link = PublicLink::for(PublicLink::SPLIT_FISCAL);

        return view('components.split-fiscal.share-panel', [
            'domId'     => self::DOM_ID,
            'publicUrl' => $link ? route('public.split-fiscal', $link->token) : null,
        ]);
    }
}
