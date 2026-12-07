<?php

namespace App\Policies;

use App\Enums\AccessModule;
use App\Models\User;
use App\Models\WatchItem;

/** The board is documentation read another way: whoever reads the cadernos sees it, whoever edits them works on it. */
class WatchItemPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canView(AccessModule::Documentation);
    }

    public function view(User $user, WatchItem $item): bool
    {
        return $user->canView(AccessModule::Documentation);
    }

    public function create(User $user): bool
    {
        return $user->canEdit(AccessModule::Documentation);
    }

    public function update(User $user, WatchItem $item): bool
    {
        return $user->canEdit(AccessModule::Documentation);
    }

    /** Which cadernos are read. */
    public function administer(User $user): bool
    {
        return $user->isAdmin();
    }
}
