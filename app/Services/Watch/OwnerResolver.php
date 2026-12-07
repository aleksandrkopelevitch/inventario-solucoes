<?php

namespace App\Services\Watch;

use App\Models\Person;
use App\Support\Fold;
use App\Support\Watch\WatchOwners;

/**
 * Reads a "Responsável" cell. Spec: docs-and-specs/proactive-watch.md §4.4.
 *
 * People are assigned only when the cell is NOTHING BUT full names the catalog
 * knows. "X, com Y" mixes who answers with who helps, a first name may be two
 * people, and a team is not an owner; choosing in any of those is a person's
 * job, not this class's.
 */
class OwnerResolver
{
    /** @var array<string, list<array{id: int, name: string}>>|null folded full name → people */
    private ?array $people = null;

    public function resolve(?string $literal, string $evidence, bool $modelSaysPerson = false): WatchOwners
    {
        if (blank($literal)) {
            return new WatchOwners([], null, false);
        }

        $folded = $this->normalize($literal);
        $unsettled = preg_match('/\b(a confirmar|a definir|tbd)\b/', $folded) === 1
            || preg_match('/\b(responsavel|dono|owner)\s+(ainda\s+)?(a (confirmar|definir)|nao definid)/', Fold::text($evidence)) === 1;

        $found = [];
        $plain = ! $unsettled;

        foreach (preg_split('/\s*[,+]\s*|\s+e\s+/', $folded, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $name) {
            $matches = $this->people()[trim($name)] ?? [];

            // Two people with one name is as unclear as none.
            if (count($matches) !== 1) {
                $plain = false;

                continue;
            }

            $found[$matches[0]['id']] = $matches[0]['name'];
        }

        return new WatchOwners(
            $plain ? $found : [],
            $literal,
            $found !== [] || $modelSaysPerson || $this->mentionsSomeone($folded),
        );
    }

    private function mentionsSomeone(string $folded): bool
    {
        foreach (array_keys($this->people()) as $name) {
            // A one-word name ("Suporte") would be found inside a team's.
            if (str_contains($name, ' ') && preg_match('/\b' . preg_quote($name, '/') . '\b/', $folded) === 1) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, list<array{id: int, name: string}>> */
    private function people(): array
    {
        if ($this->people === null) {
            $this->people = [];

            foreach (Person::query()->toBase()->get(['id', 'name']) as $person) {
                $this->people[$this->normalize($person->name)][] = ['id' => (int) $person->id, 'name' => $person->name];
            }
        }

        return $this->people;
    }

    private function normalize(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', Fold::text($text)));
    }
}
