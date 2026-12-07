<?php

namespace App\Support\Watch;

/** Who answers for an item, as far as the page makes it plain. */
final readonly class WatchOwners
{
    /**
     * @param  array<int, string>  $people  person id → name; empty when the page is not plain about it
     * @param  string|null  $literal  the page's own words
     */
    public function __construct(
        public array $people,
        public ?string $literal,
        public bool $namesSomeone,
    ) {}

    public function flag(): ?string
    {
        return match (true) {
            $this->people !== [] => null,
            $this->namesSomeone  => 'Responsável a confirmar',
            default              => 'Sem responsável',
        };
    }
}
