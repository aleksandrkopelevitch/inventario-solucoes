<?php

namespace App\Enums;

/** Why an item was dismissed. Only "not a task" says iSol read the page wrong. */
enum WatchDismissal: string
{
    case NotATask = 'not_a_task';
    case Solved = 'solved';
    case NotApplicable = 'not_applicable';
    case Duplicate = 'duplicate';

    public function label(): string
    {
        return match ($this) {
            self::NotATask      => 'Não é tarefa',
            self::Solved        => 'Já foi resolvido',
            self::NotApplicable => 'Não se aplica mais',
            self::Duplicate     => 'Duplicado',
        };
    }
}
