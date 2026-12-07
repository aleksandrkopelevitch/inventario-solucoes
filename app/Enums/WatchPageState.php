<?php

namespace App\Enums;

/** How an item and the page it came from agree, as of the last reading. */
enum WatchPageState: string
{
    case InSync = 'in_sync';
    case Vanished = 'vanished';
    case StillOpen = 'still_open';

    /** This page says done, but a page joined to it does not yet. */
    case Closed = 'closed';

    public function flag(): ?string
    {
        return match ($this) {
            self::InSync    => null,
            self::Vanished  => 'Sumiu da página',
            self::StillOpen => 'Página ainda não atualizada',
            self::Closed    => 'Concluído só em uma das páginas',
        };
    }
}
