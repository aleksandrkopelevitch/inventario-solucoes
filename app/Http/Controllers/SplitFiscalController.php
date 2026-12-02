<?php

namespace App\Http\Controllers;

use App\Actions\SplitFiscal\RefreshSplitFiscalBoard;
use App\Http\Requests\SplitFiscalBoardRequest;
use App\Models\PublicLink;
use App\Models\SplitFiscalExecution;
use App\Services\SplitFiscal\SplitFiscalBoard;
use App\Support\SplitFiscal\SplitFiscalFlows;
use App\Support\SplitFiscal\SplitFiscalUrls;
use App\View\Components\SplitFiscal\Board;
use App\View\Components\SplitFiscal\Feed;
use App\View\Components\SplitFiscal\Processes;
use App\View\Components\SplitFiscal\SharePanel;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

/**
 * The Split Fiscal dashboard for Leo staff (`/split-fiscal`): any account,
 * signed in through Entra like `/docs`. It reads the local copy the
 * schedule keeps (`split-fiscal:sync`) and never Digibee directly, except for
 * "Atualizar agora", which runs that same sync behind a global cooldown.
 *
 * The magic link (`PublicSplitFiscalController`) is the same board with
 * different URLs (`SplitFiscalUrls`).
 */
class SplitFiscalController extends Controller
{
    public function index(SplitFiscalBoardRequest $request): View
    {
        return view('split-fiscal.index', [
            'board' => $request->board(),
            'urls'  => SplitFiscalUrls::internal(),
        ]);
    }

    /** The poll: nothing until a read newer than the one on screen has finished. */
    public function board(SplitFiscalBoardRequest $request): JsonResponse
    {
        return self::poll($request, SplitFiscalUrls::internal());
    }

    public function refresh(SplitFiscalBoardRequest $request, RefreshSplitFiscalBoard $refresh): JsonResponse
    {
        return self::refreshed($refresh->handle($request->user()), $request->board(), SplitFiscalUrls::internal());
    }

    /** The stored request and response of one execution, for the dialog. */
    public function execution(SplitFiscalExecution $execution): JsonResponse
    {
        return self::payloads($execution, SplitFiscalUrls::internal());
    }

    public function share(): JsonResponse
    {
        $this->authorize('share', SplitFiscalExecution::class);

        PublicLink::generate(PublicLink::SPLIT_FISCAL, auth()->user());

        return response()->json([
            'type'           => 'success',
            'message'        => 'Link público gerado.',
            'updatableSlots' => [SharePanel::slot()],
        ]);
    }

    /** Revokes the magic link — the old URL stops resolving at once. */
    public function unshare(): JsonResponse
    {
        $this->authorize('share', SplitFiscalExecution::class);

        PublicLink::revoke(PublicLink::SPLIT_FISCAL);

        return response()->json([
            'type'           => 'success',
            'message'        => 'Acesso público revogado.',
            'updatableSlots' => [SharePanel::slot()],
        ]);
    }

    // ── shared with the magic link ─────────────────────────────────────

    public static function poll(SplitFiscalBoardRequest $request, SplitFiscalUrls $urls): JsonResponse
    {
        // The cheap answer first: one indexed max(), and no render, while the
        // screen already shows the newest read.
        if (SplitFiscalBoard::version() <= $request->shownVersion()) {
            return response()->json([]);
        }

        $board = $request->board();

        return response()->json(['updatableSlots' => self::slots($board, $urls)]);
    }

    /** @param  array{type: string, message: string}  $result */
    public static function refreshed(array $result, SplitFiscalBoard $board, SplitFiscalUrls $urls): JsonResponse
    {
        return response()->json($result + ['updatableSlots' => self::slots($board, $urls)]);
    }

    /** @return list<array{id: string, content: string}> the three swapped parts, top to bottom */
    private static function slots(SplitFiscalBoard $board, SplitFiscalUrls $urls): array
    {
        return [Board::slot($board, $urls), Feed::slot($board, $urls), Processes::slot($board)];
    }

    public static function payloads(SplitFiscalExecution $execution, SplitFiscalUrls $urls): JsonResponse
    {
        $step = SplitFiscalFlows::step($execution->pipeline);

        return response()->json([
            'content' => view('split-fiscal.payloads', [
                'execution' => $execution,
                'step'      => $step,
                'process'   => $step ? SplitFiscalFlows::processName($step['process']) : null,
                'shared'    => $urls->isShared(),
            ])->render(),
        ]);
    }
}
