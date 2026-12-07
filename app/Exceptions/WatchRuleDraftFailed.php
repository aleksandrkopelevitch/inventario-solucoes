<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** "Ensinar o iSol" got no rule back. A 422: nothing is broken, and asking again usually works. */
class WatchRuleDraftFailed extends RuntimeException
{
    public static function unreadable(): self
    {
        return new self('O iSol não conseguiu montar a regra. Explique de outro jeito ou tente de novo.');
    }

    public static function unavailable(): self
    {
        return new self('O iSol demorou demais para responder. Tente de novo em instantes.');
    }

    public function render(Request $request): ?JsonResponse
    {
        return $request->wantsJson() ? response()->json(['message' => $this->getMessage(), 'type' => 'warning'], 422) : null;
    }
}
