<?php

namespace App\Actions\Watch;

use App\Enums\WatchColumn;
use App\Enums\WatchEventType;
use App\Enums\WatchKind;
use App\Enums\WatchOrigin;
use App\Enums\WatchStatement;
use App\Models\Solution;
use App\Models\WatchItem;
use App\Services\Watch\WatchBoard;

/**
 * "N soluções ativas sem responsável": ONE card for the whole catalog, so it does
 * not flood the board. Its panel lists them live; it closes itself at zero.
 */
class SyncOwnerlessCard
{
    public function __construct(private readonly WatchBoard $board) {}

    public function handle(): void
    {
        $count = Solution::query()->ownerless()->count();
        $card = WatchItem::query()->where('kind', WatchKind::OwnerlessSolutions)->whereNull('completed_at')->latest('id')->first();

        if ($count === 0) {
            if ($card?->isOpen()) {
                $this->board->move([$card], WatchColumn::Done, null, 'Toda solução ativa tem responsável');
            }

            return;
        }

        $title = $count === 1 ? '1 solução ativa sem responsável' : "{$count} soluções ativas sem responsável";

        if ($card !== null) {
            $card->update(['title' => $title]);

            return;
        }

        $card = new WatchItem([
            'kind'         => WatchKind::OwnerlessSolutions,
            'statement'    => WatchStatement::Fact,
            'origin'       => WatchOrigin::Computed,
            'title'        => $title,
            'instructions' => ['Abra cada solução e vincule uma pessoa como owner técnico, gestor ou suporte.'],
        ]);

        $card->forceFill(['board_column' => WatchColumn::Triage])->save();
        $card->log(WatchEventType::Detected, 'Encontrado no catálogo');
    }
}
