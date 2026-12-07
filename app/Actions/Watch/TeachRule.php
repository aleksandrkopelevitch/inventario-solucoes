<?php

namespace App\Actions\Watch;

use App\Enums\WatchRuleScope;
use App\Models\User;
use App\Models\WatchItem;
use App\Models\WatchRule;
use App\Services\Watch\WatchBoard;
use App\Support\Watch\ClearTextSecrets;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Saves a rule and applies it to what the person saw: the ticked items leave, the others are its exceptions. */
class TeachRule
{
    public function __construct(private readonly WatchBoard $board) {}

    /**
     * @param  list<int>  $shown  the items the preview listed
     * @param  list<int>  $ticked  the ones that leave the board
     */
    public function handle(WatchItem $item, string $text, WatchRuleScope $scope, array $shown, array $ticked, User $by): WatchRule
    {
        return DB::transaction(function () use ($item, $text, $scope, $shown, $ticked, $by) {
            $rule = WatchRule::query()->create([
                'text'                  => ClearTextSecrets::redact(Str::squish($text))[0],
                'kind'                  => $item->kind,
                'scope'                 => $scope,
                'notebook_id'           => $item->page->notebook_id,
                'documentation_page_id' => $item->documentation_page_id,
                'example'               => (string) $item->evidence,
                'source_item_id'        => $item->getKey(),
                'created_by_id'         => $by->getKey(),
            ]);

            // Asked again: the ids came from a form, and the board may have moved on.
            foreach (WatchRule::candidates($item, $scope)->whereKey([...$shown, ...$ticked])->get() as $other) {
                if (in_array($other->getKey(), $ticked, true)) {
                    $this->board->hold($other, $rule, $by);
                } else {
                    $rule->spare($other);
                    $this->board->confirm($other, $by);
                }
            }

            return $rule;
        });
    }
}
