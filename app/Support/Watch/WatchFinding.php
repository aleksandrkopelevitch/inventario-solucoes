<?php

namespace App\Support\Watch;

use App\Enums\WatchKind;
use App\Enums\WatchRisk;
use App\Enums\WatchStatement;

/** One item that survived the validator: everything in it is on the page, or computed from what is. */
final readonly class WatchFinding
{
    /**
     * @param  list<string>  $impact
     * @param  list<string>  $instructions
     * @param  list<string>  $contacts
     * @param  list<string>  $hashes  of the cited lines, the item's own first
     * @param  list<string>  $notes  what the validator dropped or replaced
     */
    public function __construct(
        public WatchKind $kind,
        public WatchStatement $statement,
        public string $title,
        public string $evidence,
        public ?string $anchor,
        public string $section,
        public ?DateLiteral $due,
        public ?PeriodLiteral $period,
        public ?DateLiteral $lastDone,
        public WatchOwners $owners,
        public ?string $status,
        public array $impact,
        public array $instructions,
        public array $contacts,
        public ?string $sourceNote,
        public array $notes,
        public array $hashes,
        public ?string $key,
        public ?WatchRisk $risk = null,
    ) {}

    /** Work that cannot harm a system: kept, and off the board. */
    public function isOutside(): bool
    {
        return $this->risk?->isOutside($this->due !== null) ?? false;
    }

    /** The flags of spec §3.2, in the words the screen will use. @return list<string> */
    public function missing(): array
    {
        $undated = match ($this->kind) {
            WatchKind::Recurring => $this->due === null && $this->lastDone === null,
            default              => $this->due === null,
        };

        return array_values(array_filter([
            $this->owners->flag(),
            $undated ? 'Sem data' : null,
            $this->kind !== WatchKind::Task && $this->instructions === [] ? 'Sem procedimento' : null,
        ]));
    }
}
