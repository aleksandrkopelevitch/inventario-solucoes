<?php

namespace App\Enums;

/** How far a rule reaches from the page it was taught on. */
enum WatchRuleScope: string
{
    case Page = 'page';
    case Notebook = 'notebook';
    case All = 'all';

    public function label(): string
    {
        return match ($this) {
            self::Page     => 'Esta página',
            self::Notebook => 'Este caderno',
            self::All      => 'Toda a documentação',
        };
    }
}
