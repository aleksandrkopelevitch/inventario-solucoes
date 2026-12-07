<?php

namespace App\Enums;

/** How the page states it. Only a fact gets deadline alerts; history is discarded. */
enum WatchStatement: string
{
    case Fact = 'fact';
    case Recommendation = 'recommendation';
    case OpenQuestion = 'open_question';
    case Historical = 'historical';

    public function label(): string
    {
        return match ($this) {
            self::Fact           => 'Fato',
            self::Recommendation => 'Recomendação',
            self::OpenQuestion   => 'Pergunta em aberto',
            self::Historical     => 'Histórico',
        };
    }
}
