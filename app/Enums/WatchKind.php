<?php

namespace App\Enums;

/** What an extracted item is about. Spec: docs-and-specs/proactive-watch.md §3.1. */
enum WatchKind: string
{
    case Task = 'task';
    case Expiration = 'expiration';
    case Recurring = 'recurring';
    case OwnerlessSolutions = 'ownerless';
    case ExposedCredential = 'exposed';

    /** The kinds the model may answer with. The other two are computed here. */
    public static function extractable(): array
    {
        return [self::Task, self::Expiration, self::Recurring];
    }

    public function label(): string
    {
        return match ($this) {
            self::Task               => 'Tarefa em aberto',
            self::Expiration         => 'Vencimento',
            self::Recurring          => 'Rotina',
            self::OwnerlessSolutions => 'Soluções sem responsável',
            self::ExposedCredential  => 'Credencial em texto aberto',
        };
    }
}
