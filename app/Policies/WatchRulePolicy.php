<?php

namespace App\Policies;

use App\Enums\AccessModule;
use App\Enums\WatchRuleScope;
use App\Models\User;
use App\Models\WatchRule;

/** Whoever edits the documentation teaches about it; a rule for all of it is an admin's. */
class WatchRulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canView(AccessModule::Documentation);
    }

    public function create(User $user, WatchRuleScope $scope): bool
    {
        return $scope === WatchRuleScope::All ? $user->isAdmin() : $user->canEdit(AccessModule::Documentation);
    }

    public function delete(User $user, WatchRule $rule): bool
    {
        return $this->create($user, $rule->scope);
    }
}
