<?php

namespace App\Support\SplitFiscal;

use App\Enums\DigibeeBoard;
use App\Models\SplitFiscalExecution;

/**
 * Where a board's links point. A board is one body on up to two surfaces —
 * its internal page (`/split-fiscal`, `/svl-erp`: any Leo account) and, for a
 * board that has one, its magic link (`/public-split-fiscal/{token}`) — that
 * differ in nothing but their URLs, the same split as
 * `App\Support\Documentation\ReaderUrls`.
 */
final class SplitFiscalUrls
{
    private function __construct(
        public readonly DigibeeBoard $board,
        private readonly ?string $token,
    ) {}

    public static function internal(DigibeeBoard $board): self
    {
        return new self($board, null);
    }

    /** The magic link — Split Fiscal's, the one board that has one. */
    public static function shared(string $token): self
    {
        return new self(DigibeeBoard::SplitFiscal, $token);
    }

    public function isShared(): bool
    {
        return $this->token !== null;
    }

    /** @param  array<string, string>  $query */
    public function page(array $query = []): string
    {
        return $this->token === null
            ? route($this->board->route('index'), $query)
            : route('public.split-fiscal', ['token' => $this->token] + $query);
    }

    /** @param  array<string, string|int>  $query */
    public function board(array $query = []): string
    {
        return $this->token === null
            ? route($this->board->route('board'), $query)
            : route('public.split-fiscal.board', ['token' => $this->token] + $query);
    }

    public function refresh(): string
    {
        return $this->token === null
            ? route($this->board->route('refresh'))
            : route('public.split-fiscal.refresh', $this->token);
    }

    public function execution(SplitFiscalExecution $execution): string
    {
        return $this->token === null
            ? route($this->board->route('executions.show'), $execution)
            : route('public.split-fiscal.executions.show', ['token' => $this->token, 'execution' => $execution]);
    }
}
