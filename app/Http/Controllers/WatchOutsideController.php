<?php

namespace App\Http\Controllers;

use App\Actions\Watch\ReviewOutside;
use App\Http\Requests\Watch\ReviewOutsideRequest;
use App\Http\Requests\Watch\WatchRequest;
use App\View\Components\Watch\Outside;
use App\View\Components\Watch\TabCount;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

/** "Fora do critério": the tasks that cannot harm a system. Spec §3.5. */
class WatchOutsideController extends Controller
{
    public function index(WatchRequest $request): View
    {
        return view('watch.outside');
    }

    public function update(ReviewOutsideRequest $request, ReviewOutside $review): JsonResponse
    {
        $left = $review->handle($request->ids('shown'), $request->ids('items'), $request->user());

        return response()->json([
            'message' => match ($left) {
                0       => 'Nenhum item saiu do painel.',
                1       => '1 item saiu do painel.',
                default => "{$left} itens saíram do painel.",
            },
            'updatableSlots' => [Outside::slot(), ...TabCount::slots()],
        ]);
    }
}
