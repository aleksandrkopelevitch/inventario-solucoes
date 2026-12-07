<?php

namespace App\Services\Watch;

use App\Enums\WatchColumn;
use App\Enums\WatchDismissal;
use App\Enums\WatchEventType;
use App\Enums\WatchKind;
use App\Enums\WatchOrigin;
use App\Enums\WatchPageState;
use App\Enums\WatchRisk;
use App\Enums\WatchStatement;
use App\Models\Person;
use App\Models\User;
use App\Models\WatchItem;
use App\Models\WatchLabel;
use App\Models\WatchRule;
use App\Support\Watch\PeriodLiteral;
use App\Support\Watch\Placement;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Everything that changes the WORK on an item: its column, owners, labels, date
 * and review. Each change is also a line of the item's history, with the person
 * who made it, or none when it was iSol.
 *
 * A change made by a person sets `kept_at`: somebody looked at this item, so it
 * never slips into "Possivelmente antigos" by itself.
 */
class WatchBoard
{
    /** @param iterable<WatchItem> $items */
    public function move(iterable $items, WatchColumn $to, ?User $by = null, ?string $why = null): void
    {
        DB::transaction(function () use ($items, $to, $by, $why) {
            foreach ($items as $item) {
                if ($item->board_column === $to || $item->dismissed_at !== null) {
                    continue;
                }

                $this->place($item, $to, $by);
                $item->log(
                    $to === WatchColumn::Done ? WatchEventType::Completed : WatchEventType::Moved,
                    $why ?? ($to === WatchColumn::Done ? 'Concluído' : "Movido para {$to->label()}"),
                    $by,
                );

                // The same work written elsewhere goes with its card.
                foreach ($item->joined()->get() as $twin) {
                    $this->place($twin, $to, $by);
                }

                if ($to === WatchColumn::Done) {
                    $this->openNextTime($item);
                }
            }
        });
    }

    /**
     * Puts an item before another of its column, or last. The whole column is
     * numbered as it stands, so what was in date order keeps that order.
     */
    public function arrange(WatchItem $item, ?int $before): void
    {
        // "Concluído" is ordered by when.
        if (! $item->isOpen()) {
            return;
        }

        DB::transaction(function () use ($item, $before) {
            $column = WatchItem::query()->onBoard()->where('board_column', $item->board_column)->get()->keyBy('id');
            $ids = $column->except([$item->getKey()])->sortBy(fn (WatchItem $other): array => $other->boardOrder())->values()->modelKeys();
            $at = array_search($before, $ids, true);
            array_splice($ids, $at === false ? count($ids) : $at, 0, [$item->getKey()]);

            foreach ($ids as $i => $id) {
                if ($column->get($id)?->position !== $i + 1) {
                    // Not `save()`: the neighbours did not change.
                    WatchItem::query()->whereKey($id)->toBase()->update(['position' => $i + 1]);
                }
            }
        });
    }

    /** @param iterable<WatchItem> $items */
    public function dismiss(iterable $items, WatchDismissal $reason, ?string $note, User $by): void
    {
        DB::transaction(function () use ($items, $reason, $note, $by) {
            foreach ($items as $item) {
                $item->forceFill(['dismissed_at' => now(), 'dismissed_reason' => $reason, 'dismissed_note' => $note])->save();
                $item->log(WatchEventType::Dismissed, "Descartado: {$reason->label()}" . ($note ? ". {$note}" : ''), $by);
            }
        });
    }

    /** A rule says it is not a task. Out of the board, and listed under the rule. */
    public function hold(WatchItem $item, WatchRule $rule, ?User $by = null): void
    {
        $item->forceFill(['dismissed_at' => now(), 'dismissed_reason' => WatchDismissal::NotATask, 'dismissed_by_rule_id' => $rule->getKey()])->save();
        $item->log(WatchEventType::Dismissed, "Descartado pela regra: {$rule->text}", $by);
    }

    /** Its rule was switched off. Nobody looked at the item itself, so `kept_at` stays. */
    public function release(WatchItem $item, User $by): void
    {
        $item->forceFill(['dismissed_at' => null, 'dismissed_reason' => null, 'dismissed_by_rule_id' => null])->save();
        $item->log(WatchEventType::Restored, 'A regra que o descartava foi desligada', $by);
    }

    /** It cannot harm a system. iSol's call on a new item; a person's on one that was on the board. */
    public function setAside(WatchItem $item, ?User $by = null): void
    {
        $item->forceFill(['dismissed_at' => now(), 'dismissed_reason' => WatchDismissal::OutOfScope])->save();
        $item->log(WatchEventType::Dismissed, 'Fora do critério' . ($item->risk === null ? '' : ": {$item->risk->label()}"), $by);
    }

    /** A later reading says it matters after all. */
    public function readmit(WatchItem $item, WatchColumn $to, ?WatchRisk $risk): void
    {
        $item->forceFill(['dismissed_at' => null, 'dismissed_reason' => null, 'board_column' => $to, 'position' => null])->save();
        $item->log(WatchEventType::Restored, 'De volta ao painel pela nova leitura da página' . ($risk === null ? '' : ": {$risk->label()}"));
    }

    public function restore(WatchItem $item, User $by): void
    {
        // "Isto é para acompanhar": the rule learns what it must not hide.
        $item->heldBy()->first()?->spare($item);
        $item->forceFill(['dismissed_by_rule_id' => null, 'dismissed_at' => null, 'dismissed_reason' => null, 'dismissed_note' => null, 'kept_at' => now()])->save();
        $item->log(WatchEventType::Restored, 'Trazido de volta ao painel', $by);
    }

    /** "Ainda vale": out of the old ones and into the columns. @param iterable<WatchItem> $items */
    public function keep(iterable $items, User $by): void
    {
        DB::transaction(function () use ($items, $by) {
            foreach ($items as $item) {
                $item->forceFill(['kept_at' => now()])->save();
                $item->log(WatchEventType::Restored, 'Ainda vale, apesar da data', $by);
            }
        });
    }

    public function confirm(WatchItem $item, User $by): void
    {
        $item->forceFill(['confirmed_at' => now(), 'kept_at' => now()])->save();
        $item->log(WatchEventType::Confirmed, 'Confirmado', $by);
    }

    /** @param list<int> $ids */
    public function assign(WatchItem $item, array $ids, ?User $by = null): void
    {
        $changes = $item->owners()->sync($ids);

        if (array_filter($changes) === []) {
            return;
        }

        $this->touch($item, $by);
        $names = Person::query()->whereKey($ids)->orderBy('name')->pluck('name');
        $item->unsetRelation('owners');
        $item->log(
            WatchEventType::Owners,
            ($names->isEmpty() ? 'Sem responsável' : 'Responsável: ' . $names->join(', ', ' e ')) . ($by === null ? ', conforme a página' : ''),
            $by,
        );
    }

    /** @param list<string> $names */
    public function label(WatchItem $item, array $names, User $by): void
    {
        DB::transaction(function () use ($item, $names, $by) {
            $labels = collect($names)->map(fn (string $name): WatchLabel => WatchLabel::named($name))->unique('id');
            $changes = $item->labels()->sync($labels->pluck('id'));

            if (array_filter($changes) === []) {
                return;
            }

            $this->touch($item, $by);
            $item->unsetRelation('labels');
            $item->log(WatchEventType::Labels, $labels->isEmpty() ? 'Sem etiquetas' : 'Etiquetas: ' . $labels->pluck('name')->join(', '), $by);

            // A label nobody uses is a typo or a finished project.
            WatchLabel::query()->whereKey($changes['detached'])->doesntHave('items')->delete();
        });
    }

    /** A date the page does not give. One that it does is changed on the page. */
    public function schedule(WatchItem $item, ?CarbonImmutable $due, User $by): void
    {
        $item->fill(['due_at' => $due, 'due_precision' => $due === null ? null : 'day']);

        if (! $item->isDirty('due_at')) {
            return;
        }

        $this->touch($item, $by);
        $item->log(WatchEventType::Date, $due === null ? 'Data removida' : "Data: {$item->dueLabel()}", $by);

        // A far date is for later; a near one brings it back. Work under way stays where it is.
        if ($due !== null && in_array($item->board_column, [WatchColumn::Triage, WatchColumn::Scheduled, WatchColumn::ToDo], true)) {
            $this->move([$item], Placement::byDate($item->kind, $due), $by);
        }
    }

    public function comment(WatchItem $item, string $text, User $by): void
    {
        $this->touch($item, $by);
        $item->log(WatchEventType::Comment, $text, $by);
    }

    /** `$other` is the same work written elsewhere: `$item` keeps both quotes and answers for both. */
    public function join(WatchItem $item, WatchItem $other, User $by): void
    {
        DB::transaction(function () use ($item, $other, $by) {
            $other->joined()->update(['joined_to_id' => $item->getKey()]);
            $other->forceFill(['joined_to_id' => $item->getKey()])->save();
            $item->owners()->syncWithoutDetaching($other->owners()->pluck('people.id'));
            $item->labels()->syncWithoutDetaching($other->labels()->pluck('watch_labels.id'));

            if ($item->due_at === null && $other->due_at !== null) {
                $item->fill(['due_at' => $other->due_at, 'due_precision' => $other->due_precision]);
            }

            $this->touch($item, $by);
            $item->unsetRelations();
            $item->log(WatchEventType::Joined, "Juntado com: {$other->title}", $by);
        });
    }

    public function separate(WatchItem $twin, User $by): void
    {
        $card = $twin->joinedTo()->first();
        $twin->forceFill(['joined_to_id' => null])->save();
        $this->touch($twin, $by);
        $card?->log(WatchEventType::Joined, "Separado de: {$twin->title}", $by);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $owners
     * @param  list<string>  $labels
     */
    public function create(array $data, ?CarbonImmutable $due, array $owners, array $labels, User $by): WatchItem
    {
        return DB::transaction(function () use ($data, $due, $owners, $labels, $by) {
            $item = new WatchItem([...$data,
                'statement'     => WatchStatement::Fact,
                'origin'        => WatchOrigin::Manual,
                'due_at'        => $due,
                'due_precision' => $due === null ? null : 'day',
            ]);

            $item->forceFill([
                'board_column'  => $due === null ? WatchColumn::ToDo : Placement::byDate($item->kind, $due),
                'created_by_id' => $by->getKey(),
                'confirmed_at'  => now(),
                'kept_at'       => now(),
            ])->save();

            $item->log(WatchEventType::Detected, 'Criado à mão', $by);
            $this->assign($item, $owners, $by);
            $this->label($item, $labels, $by);

            return $item;
        });
    }

    /**
     * The page says it is done. A card that stands for several pages waits for all
     * of them: one page's "Concluído" must not hide what another still asks.
     */
    public function concludeFromPage(WatchItem $item): void
    {
        if (! $item->isOpen()) {
            return;
        }

        $card = $item->joined_to_id === null ? $item : $item->joinedTo()->first();

        if ($item->joined_to_id !== null) {
            $this->place($item, WatchColumn::Done, null);
            $item->log(WatchEventType::Completed, 'Concluído na documentação');
            $card?->log(WatchEventType::Page, "Concluído na documentação: {$item->title}");

            if ($card === null || $card->page_state !== WatchPageState::Closed) {
                return;
            }
        }

        if ($card->joined()->open()->exists()) {
            $card->forceFill(['page_state' => WatchPageState::Closed])->save();
            $card->log(WatchEventType::Page, 'Concluído em uma das páginas; falta a outra');

            return;
        }

        $this->move([$card], WatchColumn::Done, null, 'Concluído na documentação');
    }

    /** The same obligation, next time round: what people decided about it comes along. */
    public function renew(WatchItem $item, CarbonImmutable $due, ?string $precision): WatchItem
    {
        $next = $item->replicate(['completed_at', 'position', 'last_alert']);
        $next->fill(['due_at' => $due, 'due_precision' => $precision]);
        $next->forceFill([
            'previous_item_id' => $item->getKey(),
            'board_column'     => Placement::byDate($item->kind, $due),
            'page_state'       => WatchPageState::InSync,
        ])->save();

        $next->owners()->sync($item->owners()->pluck('people.id'));
        $next->labels()->sync($item->labels()->pluck('watch_labels.id'));
        $next->log(WatchEventType::Detected, "Próxima vez: {$next->dueLabel()}");

        return $next;
    }

    /** "Programado" → "A fazer", once it is time. Returns how many moved. */
    public function startDue(): int
    {
        $due = WatchItem::query()->open()->where('board_column', WatchColumn::Scheduled)->whereNotNull('due_at')->get()
            ->filter(fn (WatchItem $item): bool => Placement::byDate($item->kind, $item->due_at) === WatchColumn::ToDo);

        foreach ($due as $item) {
            $this->move([$item], WatchColumn::ToDo, null, "Hora de começar: vence {$item->dueLabel()}");
        }

        return $due->count();
    }

    private function place(WatchItem $item, WatchColumn $to, ?User $by): void
    {
        $done = $to === WatchColumn::Done;

        $item->forceFill([
            'board_column' => $to,
            'position'     => null,
            'completed_at' => $done ? now() : null,
            'page_state'   => match (true) {
                $item->origin !== WatchOrigin::Extracted || $item->page_state === WatchPageState::Vanished => $item->page_state,
                // Concluded by a person: the page still asks for it until somebody edits it.
                $done && $by !== null => WatchPageState::StillOpen,
                default               => WatchPageState::InSync,
            },
        ]);

        $this->touch($item, $by);
    }

    private function openNextTime(WatchItem $item): void
    {
        if ($item->kind !== WatchKind::Recurring || $item->period_every === null || $item->nextCycle()->exists()) {
            return;
        }

        // Counted from the date it was due, so a quarterly job done early stays quarterly.
        $period = PeriodLiteral::of($item->period_every, $item->period_unit);
        $next = $period->after($item->due_at ?? CarbonImmutable::now());

        while ($next->isPast()) {
            $next = $period->after($next);
        }

        $this->renew($item, $next, 'day');
    }

    private function touch(WatchItem $item, ?User $by): void
    {
        if ($by !== null) {
            $item->forceFill(['kept_at' => now()]);
        }

        $item->save();
    }
}
