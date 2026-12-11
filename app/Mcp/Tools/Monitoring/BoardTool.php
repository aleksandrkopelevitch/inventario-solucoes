<?php

namespace App\Mcp\Tools\Monitoring;

use App\Enums\AccessModule;
use App\Enums\DigibeeBoard;
use App\Mcp\Tool;
use App\Support\SplitFiscal\SplitFiscalFlows;
use Carbon\CarbonInterface;

/**
 * What the two "Monitoramento Digibee" tools share: which board, and how a
 * time reads.
 *
 * They read the boards' LOCAL copy (`split_fiscal_executions`), never Digibee:
 * the same rows, outcomes, messages and redaction the screens show, at no cost
 * to the server's Digibee session. So `module()` is null — the boards open to
 * every Leo account in the browser (`/split-fiscal`, `/svl-erp`, `/vtex`), and a tool
 * must not ask for more than its screen does. The live log tools stay the
 * Integrations module's; these point to them for what the copy does not hold.
 */
abstract class BoardTool implements Tool
{
    public function module(): ?AccessModule
    {
        return null;
    }

    /** @return list<string> the board keys, as the schema's enum */
    protected static function boardKeys(): array
    {
        return array_map(fn (DigibeeBoard $board) => $board->value, DigibeeBoard::cases());
    }

    /** One line per board, for a description: what each one watches. */
    protected static function boardLines(): string
    {
        return collect(DigibeeBoard::cases())
            ->map(fn (DigibeeBoard $board) => '- "' . $board->value . '" (' . $board->title() . '): ' . $board->config('description')
                . ' Pipelines: ' . implode(', ', SplitFiscalFlows::pipelines($board)) . '.')
            ->implode("\n");
    }

    protected static function board(?string $value): ?DigibeeBoard
    {
        return DigibeeBoard::tryFrom(strtolower(trim((string) $value)));
    }

    /** ISO 8601 in the display time zone (Brasília) — what the screen shows. */
    protected static function at(?CarbonInterface $at): ?string
    {
        return $at?->copy()->setTimezone((string) config('app.display_timezone'))->toIso8601String();
    }
}
