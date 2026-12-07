<?php

namespace App\Enums;

/**
 * Where the work on an item is. Fixed: the schedule and the reconciliation move
 * items between these. Spec: docs-and-specs/proactive-watch.md §8.1.
 */
enum WatchColumn: string
{
    case Triage = 'triage';
    case Scheduled = 'scheduled';
    case ToDo = 'todo';
    case InProgress = 'in_progress';
    case Waiting = 'waiting';
    case Done = 'done';

    public function label(): string
    {
        return match ($this) {
            self::Triage     => 'Triagem',
            self::Scheduled  => 'Programado',
            self::ToDo       => 'A fazer',
            self::InProgress => 'Em andamento',
            self::Waiting    => 'Aguardando terceiros',
            self::Done       => 'Concluído',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::Triage     => 'O iSol encontrou e espera alguém olhar.',
            self::Scheduled  => 'Tem data, e ainda não é hora de começar.',
            self::ToDo       => 'Já pode começar.',
            self::InProgress => 'Alguém está cuidando.',
            self::Waiting    => 'Parado em um fornecedor ou em outra área.',
            self::Done       => 'Concluídos nos últimos 30 dias.',
        };
    }

    /** The columns of the work itself are the ones a visit starts with. */
    public function startsOpen(): bool
    {
        return in_array($this, [self::ToDo, self::InProgress, self::Waiting], true);
    }
}
