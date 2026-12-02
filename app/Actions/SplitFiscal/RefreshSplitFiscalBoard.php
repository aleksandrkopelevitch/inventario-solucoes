<?php

namespace App\Actions\SplitFiscal;

use App\Models\SplitFiscalSync;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * "Atualizar agora" on the Split Fiscal dashboard, from either surface.
 *
 * The cooldown is GLOBAL — once in `split_fiscal.refresh_cooldown_seconds` for
 * everybody, not per person — because what it protects is the one Digibee
 * account whose session the server holds: two people, two tabs or a
 * magic-link visitor pressing at once are still one account's burst. The
 * browser mirrors it (the button comes back disabled until `cooldownUntil()`),
 * but this is what holds the line.
 */
class RefreshSplitFiscalBoard
{
    public const COOLDOWN_KEY = 'split-fiscal:refresh-cooldown';

    public function __construct(private readonly SyncSplitFiscalExecutions $sync) {}

    /** @return array{type: string, message: string} */
    public function handle(?User $user): array
    {
        $seconds = (int) config('split_fiscal.refresh_cooldown_seconds');

        if (! Cache::add(self::COOLDOWN_KEY, now()->addSeconds($seconds)->getTimestamp(), $seconds)) {
            $left = max(1, (int) Cache::get(self::COOLDOWN_KEY, 0) - now()->getTimestamp());

            return ['type' => 'warning', 'message' => "O painel acabou de ser atualizado. Aguarde {$left}s para atualizar de novo."];
        }

        $run = $this->sync->handle(SplitFiscalSync::TRIGGER_BUTTON, $user);

        if ($run === null) {
            return ['type' => 'info', 'message' => 'Uma atualização já está em andamento. O painel mostra o resultado assim que ela terminar.'];
        }

        if ($run->error !== null) {
            return ['type' => 'warning', 'message' => $run->error];
        }

        return ['type' => 'success', 'message' => $run->fetched === 0
            ? 'Painel atualizado — nenhuma execução nova.'
            : "Painel atualizado — {$run->fetched} " . ($run->fetched === 1 ? 'execução lida' : 'execuções lidas') . '.'];
    }

    /** When the button may be pressed again, or null when it may now. */
    public static function cooldownUntil(): ?CarbonImmutable
    {
        $until = Cache::get(self::COOLDOWN_KEY);

        return is_int($until) && $until > now()->getTimestamp() ? CarbonImmutable::createFromTimestamp($until) : null;
    }
}
