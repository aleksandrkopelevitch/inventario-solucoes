<?php

namespace App\Http\Controllers;

use App\Http\Requests\Watch\WatchNotebookRequest;
use App\Models\Notebook;
use App\Models\WatchItem;
use App\View\Components\Watch\Notebooks;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

/** "Cadernos acompanhados": which ones iSol reads, and how the last reading went. Admin only. */
class WatchNotebookController extends Controller
{
    public function index(): View
    {
        $this->authorize('administer', WatchItem::class);

        return view('watch.notebooks');
    }

    public function update(WatchNotebookRequest $request, Notebook $notebook): JsonResponse
    {
        $enabled = $request->boolean('enabled');
        $notebook->forceFill(['watch_enabled' => $enabled])->save();

        return response()->json([
            'message'        => $enabled ? 'O iSol lê este caderno na próxima leitura.' : 'O iSol não lê mais este caderno, e os itens dele saíram do painel.',
            'updatableSlots' => [Notebooks::slot()],
        ]);
    }
}
