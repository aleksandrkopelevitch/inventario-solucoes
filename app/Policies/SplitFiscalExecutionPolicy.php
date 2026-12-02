<?php

namespace App\Policies;

use App\Models\User;

/**
 * Named after `SplitFiscalExecution` so policy discovery finds it.
 *
 * The Split Fiscal dashboard is open to every account (like `/docs` and the
 * ecosystem map, it belongs to no module); what is gated is handing it to
 * people outside Leo. Generating or revoking its magic link is an admin's
 * call, like the spreadsheet's and a caderno's.
 */
class SplitFiscalExecutionPolicy
{
    public function share(User $user): bool
    {
        return $user->isAdmin();
    }
}
