<?php

namespace App\Http\Controllers;

use App\Actions\SplitFiscal\RefreshSplitFiscalBoard;
use App\Enums\DigibeeBoard;
use App\Http\Requests\BoardTableRequest;
use App\Http\Requests\SplitFiscalBoardRequest;
use App\Models\PublicLink;
use App\Models\SplitFiscalExecution;
use App\Services\SplitFiscal\SplitFiscalBoard;
use App\Support\SplitFiscal\BoardTable;
use App\Support\SplitFiscal\SplitFiscalFlows;
use App\Support\SplitFiscal\SplitFiscalUrls;
use App\View\Components\SplitFiscal\Board;
use App\View\Components\SplitFiscal\Feed;
use App\View\Components\SplitFiscal\Processes;
use App\View\Components\SplitFiscal\SharePanel;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The "Monitoramento Digibee" boards for Leo staff — `/split-fiscal` and
 * `/svl-erp`, one route group per board whose `board` default says which
 * (routes/web.php, App\Enums\DigibeeBoard): any account, signed in through
 * Entra like `/docs`. A board reads the local copy the schedule keeps
 * (`digibee-board:sync`) and never Digibee directly, except for "Atualizar
 * agora", which runs that same sync behind a global cooldown.
 *
 * Split Fiscal's magic link (`PublicSplitFiscalController`) is the same board
 * with different URLs (`SplitFiscalUrls`).
 */
class SplitFiscalController extends Controller
{
    public function index(SplitFiscalBoardRequest $request): View|JsonResponse
    {
        $urls = SplitFiscalUrls::internal($request->digibeeBoard());

        if ($request->wantsJson()) {
            return self::feedPage($request, $urls);
        }

        return view('split-fiscal.index', [
            'board' => $request->board(),
            'urls'  => $urls,
        ]);
    }

    /** The poll: nothing until a read newer than the one on screen has finished. */
    public function board(SplitFiscalBoardRequest $request): JsonResponse
    {
        return self::poll($request, SplitFiscalUrls::internal($request->digibeeBoard()));
    }

    public function refresh(SplitFiscalBoardRequest $request, RefreshSplitFiscalBoard $refresh): JsonResponse
    {
        $board = $request->digibeeBoard();

        return self::refreshed($refresh->handle($board, $request->user()), $request->board(), SplitFiscalUrls::internal($board));
    }

    /** The stored request and response of one execution, for the dialog. */
    public function execution(SplitFiscalExecution $execution): JsonResponse
    {
        return self::payloads($execution, SplitFiscalUrls::internal(DigibeeBoard::current()));
    }

    /**
     * A pipeline's request fields as a table, under the feed's filters
     * (App\Support\SplitFiscal\BoardTable): the VTEX price updates.
     */
    public function table(BoardTableRequest $request): View
    {
        $board = $request->board();
        $table = $request->table();

        return view('split-fiscal.table', [
            'board' => $board,
            'table' => $table,
            'urls'  => SplitFiscalUrls::internal($board->digibeeBoard),
            'rows'  => SplitFiscalBoard::paged($table->query($board), BoardTable::PER_PAGE)
                ->appends($board->filters())
                ->fragment('ultimas-execucoes'),
            // The rollup's count when it can answer (no search): counting the
            // executions themselves is ~2 million rows on VTEX's price table.
            'total' => $board->countFromRollup($table->pipeline) ?? $table->query($board)->reorder()->count(),
            'note'  => $board->detailNote([$table->pipeline]),
        ]);
    }

    /**
     * The same rows as CSV, all of them: semicolon-separated with a UTF-8 BOM,
     * like the catalog's export, so Excel in PT-BR opens it into columns.
     */
    public function exportTable(BoardTableRequest $request): StreamedResponse
    {
        $board = $request->board();
        $table = $request->table();

        return response()->streamDownload(function () use ($board, $table): void {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $table->header(), ';', '"', '');

            foreach ($table->each($board) as $execution) {
                fputcsv($out, $table->line($execution), ';', '"', '');
            }

            fclose($out);
        }, $table->filename($board), ['Content-Type' => 'text/csv; charset=UTF-8']);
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
        if (SplitFiscalBoard::version($urls->board) <= $request->shownVersion()) {
            return response()->json([]);
        }

        $board = $request->board();

        return response()->json(['updatableSlots' => self::slots($board, $urls)]);
    }

    /**
     * One page of the feed, alone: its links (`data-ak-slot-link`) fetch the
     * board's own URL as JSON and swap only this slot. Re-rendering the cards
     * and the chart for every page was what made paging heavy (2026-12-16);
     * the same URL opened in a tab is still the whole page.
     */
    public static function feedPage(SplitFiscalBoardRequest $request, SplitFiscalUrls $urls): JsonResponse
    {
        return response()->json(['updatableSlots' => [Feed::slot($request->board(), $urls)]]);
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

    /**
     * The dialog's content. An execution of ANOTHER board's pipeline is a 404
     * here: the id is sequential, and one board's page must not open the
     * payloads of another (Split Fiscal's magic link above all).
     */
    public static function payloads(SplitFiscalExecution $execution, SplitFiscalUrls $urls): JsonResponse
    {
        abort_unless($execution->belongsToBoard($urls->board), 404);

        $step = SplitFiscalFlows::step($urls->board, $execution->pipeline);

        return response()->json([
            'content' => view('split-fiscal.payloads', [
                'execution'    => $execution,
                'digibeeBoard' => $urls->board,
                'step'         => $step,
                'process'      => $step ? SplitFiscalFlows::processName($urls->board, $step['process']) : null,
                'shared'       => $urls->isShared(),
            ])->render(),
        ]);
    }
}
