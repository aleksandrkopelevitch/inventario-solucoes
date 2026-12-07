<?php

namespace App\Enums;

/**
 * What happens if nobody does a task, by the model's reading of the page. It decides
 * what belongs on the board: iSol follows what can harm a system, and not the inner
 * work of each application. Spec: docs-and-specs/proactive-watch.md §3.5.
 */
enum WatchRisk: string
{
    case System = 'system';
    case Exposure = 'exposure';
    case Ownerless = 'ownerless';
    case Unsure = 'unsure';
    case Project = 'project';
    case Internal = 'internal';

    /** Not for the board. A project that is not live yet only counts with a date. */
    public function isOutside(bool $dated): bool
    {
        return $this === self::Internal || ($this === self::Project && ! $dated);
    }

    public function label(): string
    {
        return match ($this) {
            self::System    => 'Pode parar ou prejudicar um sistema em uso',
            self::Exposure  => 'Pode expor dados ou senhas',
            self::Ownerless => 'Pode deixar um sistema sem responsável',
            self::Unsure    => 'Não está claro se prejudica um sistema em uso',
            self::Project   => 'Projeto que ainda não está em uso',
            self::Internal  => 'Tarefa interna da aplicação, do projeto ou da equipe',
        };
    }
}
