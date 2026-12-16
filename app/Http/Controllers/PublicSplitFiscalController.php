<?php

namespace App\Http\Controllers;

use App\Actions\SplitFiscal\RefreshSplitFiscalBoard;
use App\Enums\DigibeeBoard;
use App\Http\Requests\SplitFiscalBoardRequest;
use App\Models\PublicLink;
use App\Models\SplitFiscalExecution;
use App\Support\SplitFiscal\SplitFiscalUrls;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

/**
 * The Split Fiscal dashboard on its magic link — no auth, the token in the URL
 * is the whole authorization (`PublicLink::SPLIT_FISCAL`), exactly like the
 * solutions spreadsheet's. The same board, payload dialog and refresh button
 * as the internal screen; a refresh from here shares the internal cooldown,
 * because it reaches Digibee as the same account.
 */
class PublicSplitFiscalController extends Controller
{
    public function show(SplitFiscalBoardRequest $request, string $token): View|JsonResponse
    {
        PublicLink::resolve(PublicLink::SPLIT_FISCAL, $token);

        if ($request->wantsJson()) {
            return SplitFiscalController::feedPage($request, SplitFiscalUrls::shared($token));
        }

        return view('public.split-fiscal', [
            'board' => $request->board(),
            'urls'  => SplitFiscalUrls::shared($token),
        ]);
    }

    public function board(SplitFiscalBoardRequest $request, string $token): JsonResponse
    {
        PublicLink::resolve(PublicLink::SPLIT_FISCAL, $token);

        return SplitFiscalController::poll($request, SplitFiscalUrls::shared($token));
    }

    public function refresh(SplitFiscalBoardRequest $request, string $token, RefreshSplitFiscalBoard $refresh): JsonResponse
    {
        PublicLink::resolve(PublicLink::SPLIT_FISCAL, $token);

        return SplitFiscalController::refreshed($refresh->handle(DigibeeBoard::SplitFiscal, null), $request->board(), SplitFiscalUrls::shared($token));
    }

    public function execution(string $token, SplitFiscalExecution $execution): JsonResponse
    {
        PublicLink::resolve(PublicLink::SPLIT_FISCAL, $token);

        return SplitFiscalController::payloads($execution, SplitFiscalUrls::shared($token));
    }
}
