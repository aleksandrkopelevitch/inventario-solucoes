<?php

namespace App\Support\SplitFiscal;

use App\Models\SplitFiscalExecution;

/**
 * Where the Split Fiscal board's links point. The board is one body on two
 * surfaces — `/split-fiscal` (any Leo account) and the magic link
 * (`/public-split-fiscal/{token}`) — that differ in nothing but their URLs,
 * the same split as `App\Support\Documentation\ReaderUrls`.
 */
final class SplitFiscalUrls
{
    private function __construct(private readonly ?string $token) {}

    public static function internal(): self
    {
        return new self(null);
    }

    public static function shared(string $token): self
    {
        return new self($token);
    }

    public function isShared(): bool
    {
        return $this->token !== null;
    }

    /** @param  array<string, string>  $query */
    public function page(array $query = []): string
    {
        return $this->token === null
            ? route('split-fiscal.index', $query)
            : route('public.split-fiscal', ['token' => $this->token] + $query);
    }

    /** @param  array<string, string|int>  $query */
    public function board(array $query = []): string
    {
        return $this->token === null
            ? route('split-fiscal.board', $query)
            : route('public.split-fiscal.board', ['token' => $this->token] + $query);
    }

    public function refresh(): string
    {
        return $this->token === null
            ? route('split-fiscal.refresh')
            : route('public.split-fiscal.refresh', $this->token);
    }

    public function execution(SplitFiscalExecution $execution): string
    {
        return $this->token === null
            ? route('split-fiscal.executions.show', $execution)
            : route('public.split-fiscal.executions.show', ['token' => $this->token, 'execution' => $execution]);
    }
}
