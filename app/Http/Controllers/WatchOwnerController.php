<?php

namespace App\Http\Controllers;

use App\Http\Requests\Watch\WatchActionRequest;
use App\Models\Person;
use Illuminate\Http\JsonResponse;

/**
 * The people an item may be given to. Not `people.*`, which belongs to the
 * catalog: an editor of the documentation may have no access to that module, so
 * this answers with a name and a company and nothing else.
 */
class WatchOwnerController extends Controller
{
    public function __invoke(WatchActionRequest $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));

        return response()->json(['results' => mb_strlen($term) < 2 ? [] : Person::query()
            ->with('company:id,name')
            ->whereFolded('name', $term)
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name', 'company_id'])
            ->map(fn (Person $person): array => ['id' => $person->id, 'name' => $person->name, 'meta' => $person->company?->name])]);
    }
}
