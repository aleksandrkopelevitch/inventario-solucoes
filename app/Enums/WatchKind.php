<?php

namespace App\Enums;

/** What an extracted item is about. Spec: docs-and-specs/proactive-watch.md §3.1. */
enum WatchKind: string
{
    case Task = 'task';
    case Expiration = 'expiration';
    case Recurring = 'recurring';

    public function label(): string
    {
        return match ($this) {
            self::Task       => 'Tarefa em aberto',
            self::Expiration => 'Vencimento',
            self::Recurring  => 'Rotina',
        };
    }
}
