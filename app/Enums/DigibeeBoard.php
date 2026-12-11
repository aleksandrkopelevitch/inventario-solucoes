<?php

namespace App\Enums;

use App\Models\PublicLink;

/**
 * The "Monitoramento Digibee" dashboards: one business process each, read the
 * same way — a local copy of a few pipelines' executions, synced every five
 * minutes with the server's Digibee session — and drawn by the same board.
 *
 * Split Fiscal came first, which is why the module's classes, tables and
 * commands carry its name (`SplitFiscal*`, `split_fiscal_*`); they serve every
 * case here. What differs between boards is configuration, one file per board
 * (`config/split_fiscal.php`, `config/svl_erp.php`, `config/vtex.php`): the systems, the process
 * map, how a payload is read (`reader`), what is never stored, the texts.
 *
 * The value is the board's URL segment and route-name prefix (`/svl-erp`,
 * `svl-erp.index`).
 */
enum DigibeeBoard: string
{
    case SplitFiscal = 'split-fiscal';
    case SvlErp = 'svl-erp';
    case Vtex = 'vtex';

    /**
     * The board the current route serves: its `board` default
     * (routes/web.php). The magic link's routes carry none — it is Split
     * Fiscal's.
     */
    public static function current(): self
    {
        $value = request()->route('board');

        return $value instanceof self ? $value : self::tryFrom((string) $value) ?? self::SplitFiscal;
    }

    /** The board's configuration file, under `config/`. */
    public function configFile(): string
    {
        return match ($this) {
            self::SplitFiscal => 'split_fiscal',
            self::SvlErp      => 'svl_erp',
            self::Vtex        => 'vtex',
        };
    }

    public function config(string $key, mixed $default = null): mixed
    {
        return config($this->configFile() . '.' . $key, $default);
    }

    public function title(): string
    {
        return (string) $this->config('title');
    }

    /** `{board}.{name}`, the board's own route names. */
    public function route(string $name): string
    {
        return $this->value . '.' . $name;
    }

    /**
     * The magic link's subject, or null for a board that has none. SVL ⇄ ERP
     * and VTEX have none: their payloads carry customers' orders and
     * registrations, which stay inside Leo.
     */
    public function publicLinkSubject(): ?string
    {
        return match ($this) {
            self::SplitFiscal        => PublicLink::SPLIT_FISCAL,
            self::SvlErp, self::Vtex => null,
        };
    }

    public function shareable(): bool
    {
        return $this->publicLinkSubject() !== null;
    }
}
