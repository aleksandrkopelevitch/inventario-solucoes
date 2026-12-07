<?php

namespace App\Enums;

/** Why an item is off the board. Only "not a task" says iSol should not have brought it. */
enum WatchDismissal: string
{
    case NotATask = 'not_a_task';
    case Solved = 'solved';
    case NotApplicable = 'not_applicable';
    case Duplicate = 'duplicate';

    /** iSol's own: the task cannot harm a system (WatchRisk). It comes back if the page changes that. */
    case OutOfScope = 'out_of_scope';

    /** @return list<self> what a person may answer */
    public static function choices(): array
    {
        return [self::NotATask, self::Solved, self::NotApplicable, self::Duplicate];
    }

    public function label(): string
    {
        return match ($this) {
            self::NotATask      => 'Não é para o iSol acompanhar',
            self::Solved        => 'Já foi resolvido',
            self::NotApplicable => 'Não se aplica mais',
            self::Duplicate     => 'Duplicado',
            self::OutOfScope    => 'Fora do critério',
        };
    }
}
