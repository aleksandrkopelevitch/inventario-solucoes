<?php

namespace App\Http\Controllers;

use App\Enums\WatchColumn;
use App\Enums\WatchDismissal;
use App\Enums\WatchKind;
use App\Http\Requests\Watch\CommentWatchItemRequest;
use App\Http\Requests\Watch\DismissWatchItemRequest;
use App\Http\Requests\Watch\JoinWatchItemRequest;
use App\Http\Requests\Watch\MoveWatchItemsRequest;
use App\Http\Requests\Watch\StaleWatchPageRequest;
use App\Http\Requests\Watch\StoreWatchItemRequest;
use App\Http\Requests\Watch\UpdateWatchItemRequest;
use App\Http\Requests\Watch\WatchActionRequest;
use App\Http\Requests\Watch\WatchRequest;
use App\Models\DocumentationPage;
use App\Models\Notebook;
use App\Models\Person;
use App\Models\WatchItem;
use App\Models\WatchLabel;
use App\Services\Watch\WatchBoard;
use App\View\Components\Watch\Board;
use App\View\Components\Watch\Checklist;
use App\View\Components\Watch\FilterChips;
use App\View\Components\Watch\ItemPanel;
use App\View\Components\Watch\Outside;
use App\View\Components\Watch\ResultsCount;
use App\View\Components\Watch\Rules;
use App\View\Components\Watch\StalePages;
use App\View\Components\Watch\TabCount;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/**
 * "Acompanhamento": what the cadernos leave to be done, and who does it.
 * Spec: docs-and-specs/proactive-watch.md §8. Every change goes through
 * WatchBoard, which writes the item's history.
 */
class WatchController extends Controller
{
    public function __construct(private readonly WatchBoard $board) {}

    public function index(WatchRequest $request): View|JsonResponse
    {
        $filters = $request->filters();

        if ($request->wantsJson()) {
            return response()->json(['updatableSlots' => [Board::slot($filters), FilterChips::slot($filters), ResultsCount::slot($filters)]]);
        }

        $onBoard = WatchItem::query()->onBoard();

        return view('watch.index', [
            'filters' => $filters,
            'opened'  => WatchItem::query()->find($request->integer('item')),
            // Only what the board has: an option that finds nothing is a dead end.
            'owners'    => Person::query()->whereIn('id', fn ($q) => $q->select('person_id')->from('watch_item_person'))->orderBy('name')->pluck('name', 'id'),
            'notebooks' => Notebook::query()->whereHas('pages', fn ($q) => $q->whereIn('id', (clone $onBoard)->select('documentation_page_id')))->orderBy('name')->pluck('name', 'id'),
            'labels'    => WatchLabel::query()->orderBy('name')->pluck('name', 'id'),
            'ownerless' => (clone $onBoard)->open()->withoutOwner()->count(),
            'overdue'   => (clone $onBoard)->overdue()->count(),
        ]);
    }

    public function stale(WatchRequest $request): View
    {
        return view('watch.stale');
    }

    public function show(WatchRequest $request, WatchItem $item): JsonResponse|RedirectResponse
    {
        return $request->wantsJson()
            ? response()->json(['content' => view('watch.panels.item', ['item' => $item, 'filters' => $request->filters()])->render()])
            // A mail's link: the board, with this card open.
            : redirect()->route('watch.index', ['item' => $item->getKey()]);
    }

    public function checklist(WatchRequest $request, DocumentationPage $page, WatchColumn $column): JsonResponse
    {
        return response()->json(['content' => view('watch.panels.checklist', ['page' => $page, 'column' => $column, 'filters' => $request->filters()])->render()]);
    }

    public function create(WatchActionRequest $request): JsonResponse
    {
        return response()->json(['content' => view('watch.panels.create', [
            'filters' => $request->filters(),
            'kinds'   => [WatchKind::Task, WatchKind::Expiration],
        ])->render()]);
    }

    public function store(StoreWatchItemRequest $request): JsonResponse
    {
        $this->board->create($request->item(), $request->due(), $request->owners(), $request->labels(), $request->user());

        return $this->saved('Item criado.', $request, close: true);
    }

    public function update(UpdateWatchItemRequest $request, WatchItem $item): JsonResponse
    {
        $this->board->assign($item, $request->owners(), $request->user());
        $this->board->label($item, $request->labels(), $request->user());

        // A date the page states is changed on the page.
        if ($item->source_due_at === null && $request->has('due')) {
            $this->board->schedule($item, $request->due(), $request->user());
        }

        return $this->saved('Alterações salvas.', $request, $item);
    }

    public function move(MoveWatchItemsRequest $request, ?WatchItem $item = null): JsonResponse
    {
        $items = $request->items();
        $first = $items->first();
        // Read before the move: the checklist on screen is the column they left.
        $from = $first?->board_column;
        $this->board->move($items, $request->column(), $request->user());

        if ($item !== null && $request->isPlaced()) {
            $this->board->arrange($item, $request->before());
        }

        $slots = $this->slots($request, $item);

        if ($item === null && $first?->page !== null) {
            $slots[] = Checklist::slot($first->page, $from, $request->filters());
        }

        return response()->json([
            'message'        => ($items->count() === 1 ? 'Movido' : $items->count() . ' itens movidos') . " para {$request->column()->label()}.",
            'updatableSlots' => $slots,
        ]);
    }

    public function confirm(WatchActionRequest $request, WatchItem $item): JsonResponse
    {
        $this->board->confirm($item, $request->user());

        return $this->saved('Item confirmado.', $request, $item);
    }

    public function dismiss(DismissWatchItemRequest $request, WatchItem $item): JsonResponse
    {
        $this->board->dismiss([$item], $request->reason(), $request->validated('note'), $request->user());

        return $this->saved('Item descartado.', $request, $item);
    }

    public function restore(WatchActionRequest $request, WatchItem $item): JsonResponse
    {
        $this->board->restore($item, $request->user());

        return response()->json([
            'message'        => 'Item de volta ao painel.',
            'updatableSlots' => [...$this->slots($request, $item), Rules::slot()],
        ]);
    }

    public function keep(WatchActionRequest $request, WatchItem $item): JsonResponse
    {
        $this->board->keep([$item], $request->user());

        return $this->saved('Item de volta ao painel.', $request, $item);
    }

    public function comment(CommentWatchItemRequest $request, WatchItem $item): JsonResponse
    {
        $this->board->comment($item, $request->validated('comment'), $request->user());

        return $this->saved('Comentário salvo.', $request, $item);
    }

    public function join(JoinWatchItemRequest $request, WatchItem $item): JsonResponse
    {
        $this->board->join($item, $request->other(), $request->user());

        return $this->saved('Itens juntados.', $request, $item);
    }

    public function separate(WatchActionRequest $request, WatchItem $item): JsonResponse
    {
        $card = $item->joinedTo;
        $this->board->separate($item, $request->user());

        return $this->saved('Itens separados.', $request, $card ?? $item);
    }

    public function stalePage(StaleWatchPageRequest $request, DocumentationPage $page): JsonResponse
    {
        $items = WatchItem::query()->watched()->stale()->where('documentation_page_id', $page->getKey())->get();

        $request->keeps()
            ? $this->board->keep($items, $request->user())
            : $this->board->dismiss($items, WatchDismissal::NotApplicable, null, $request->user());

        return $this->saved($request->keeps() ? 'Itens de volta ao painel.' : 'Itens descartados.', $request);
    }

    private function saved(string $message, WatchRequest $request, ?WatchItem $item = null, bool $close = false): JsonResponse
    {
        return response()->json(array_filter([
            'message'        => $message,
            'updatableSlots' => $this->slots($request, $item),
            'js'             => $close ? "document.querySelector('[data-ak-panel-close]')?.click()" : null,
        ]));
    }

    /**
     * The client skips a slot that is not on its page, so every tab is answered.
     *
     * @return list<array{id: string, content: string}>
     */
    private function slots(WatchRequest $request, ?WatchItem $item = null): array
    {
        $filters = $request->filters();

        return [
            Board::slot($filters),
            ResultsCount::slot($filters),
            StalePages::slot(),
            Outside::slot(),
            ...TabCount::slots(),
            ...($item === null ? [] : [ItemPanel::slot($item->fresh(), $filters)]),
        ];
    }
}
