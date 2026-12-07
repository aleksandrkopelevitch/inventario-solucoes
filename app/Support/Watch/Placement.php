<?php

namespace App\Support\Watch;

use App\Enums\WatchColumn;
use App\Enums\WatchKind;
use App\Enums\WatchRisk;
use App\Enums\WatchStatement;
use App\Models\WatchItem;
use App\Support\Fold;
use Carbon\CarbonImmutable;

/** The column an item enters by. Spec: docs-and-specs/proactive-watch.md §8.1. */
final class Placement
{
    private const IN_PROGRESS = '/\bem (andamento|analise|execucao|homologacao|validacao|construcao|desenvolvimento|progresso|teste)/';

    private const WAITING = '/\b(aguardando|bloquead)/';

    /** What the page says about the work comes first, then the date, then whether anybody is named. */
    public static function of(WatchFinding $finding, ?CarbonImmutable $due): WatchColumn
    {
        $status = Fold::text((string) $finding->status);

        return match (true) {
            $finding->statement !== WatchStatement::Fact                      => WatchColumn::Triage,
            $finding->risk === WatchRisk::Unsure                              => WatchColumn::Triage,
            preg_match(self::WAITING, $status) === 1                          => WatchColumn::Waiting,
            preg_match(self::IN_PROGRESS, $status) === 1                      => WatchColumn::InProgress,
            $due !== null                                                     => self::byDate($finding->kind, $due),
            $finding->owners->people !== [] || $finding->owners->namesSomeone => WatchColumn::ToDo,
            default                                                           => WatchColumn::Triage,
        };
    }

    public static function byDate(WatchKind $kind, CarbonImmutable $due): WatchColumn
    {
        return WatchItem::startsAt($kind, $due)->isFuture() ? WatchColumn::Scheduled : WatchColumn::ToDo;
    }
}
