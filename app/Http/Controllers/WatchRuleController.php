<?php

namespace App\Http\Controllers;

use App\Actions\Watch\RetireRule;
use App\Actions\Watch\TeachRule;
use App\Http\Requests\Watch\DraftWatchRuleRequest;
use App\Http\Requests\Watch\RetireWatchRuleRequest;
use App\Http\Requests\Watch\StoreWatchRuleRequest;
use App\Http\Requests\Watch\WatchRequest;
use App\Models\WatchItem;
use App\Models\WatchRule;
use App\Services\Watch\RuleDrafter;
use App\View\Components\Watch\Board;
use App\View\Components\Watch\ItemPanel;
use App\View\Components\Watch\ResultsCount;
use App\View\Components\Watch\Rules;
use App\View\Components\Watch\Teach;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

/** "Ensinar o iSol" and "Regras": what is not a task, taught by whoever knows. Spec §4.6. */
class WatchRuleController extends Controller
{
    public function index(WatchRequest $request): View
    {
        return view('watch.rules');
    }

    public function draft(DraftWatchRuleRequest $request, WatchItem $item, RuleDrafter $drafter): JsonResponse
    {
        $draft = $drafter->draft($item, $request->validated('why'), $request->scope());

        return response()->json(['updatableSlots' => [Teach::slot($item, $request->filters(), [...$draft, 'scope' => $request->scope()])]]);
    }

    public function store(StoreWatchRuleRequest $request, WatchItem $item, TeachRule $teach): JsonResponse
    {
        $teach->handle($item, $request->validated('text'), $request->scope(), $request->ids('shown'), $request->ids('items'), $request->user());
        $filters = $request->filters();

        return response()->json([
            'message'        => 'Regra salva. Vale a partir da próxima leitura.',
            'updatableSlots' => [Board::slot($filters), ResultsCount::slot($filters), Rules::slot(), ItemPanel::slot($item->fresh(), $filters)],
        ]);
    }

    public function destroy(RetireWatchRuleRequest $request, WatchRule $rule, RetireRule $retire): JsonResponse
    {
        $back = $retire->handle($rule, $request->user());

        return response()->json([
            'message' => 'Regra desligada.' . match ($back) {
                0       => '',
                1       => ' 1 item voltou ao painel.',
                default => " {$back} itens voltaram ao painel.",
            },
            'updatableSlots' => [Rules::slot()],
        ]);
    }
}
