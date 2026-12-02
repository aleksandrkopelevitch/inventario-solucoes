<?php

namespace App\Enums;

/**
 * How one Split Fiscal execution ended, as a non-technical reader is told it.
 * `Unknown` is shown in amber rather than guessed green: the pipeline answered
 * without saying whether it worked.
 */
enum SplitFiscalOutcome: string
{
    case Success = 'success';
    case Error = 'error';
    case Unknown = 'unknown';

    public function label(): string
    {
        return match ($this) {
            self::Success => 'Sucesso',
            self::Error   => 'Erro',
            self::Unknown => 'Sem confirmação',
        };
    }

    /** The tone name the board's markup is keyed on (ok / bad / warn). */
    public function tone(): string
    {
        return match ($this) {
            self::Success => 'ok',
            self::Error   => 'bad',
            self::Unknown => 'warn',
        };
    }
}
