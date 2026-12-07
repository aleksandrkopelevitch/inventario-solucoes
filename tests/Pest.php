<?php

use App\Enums\UserRole;
use App\Models\Notebook;
use App\Models\Solution;
use App\Models\User;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests boot the full application (via Tests\TestCase, which resolves
| the app from bootstrap/app.php). Unit tests stay framework-free unless they
| opt into the base case explicitly.
|
*/

pest()->extend(TestCase::class)->in('Feature');

require_once __DIR__ . '/Support/watch.php';

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * A caderno that documents `$solution` — the indirection every "documentation
 * about system X" fixture needs now that a Solution owns no pages of its own.
 *
 * Pass the same solution twice to get two cadernos about it; pass several
 * solutions to one call to get the shape the module exists for, one body of
 * text describing all of them.
 */
/** An admin account. Shared here because three files call it, and a helper
 * declared in one test file exists only when that file loaded first. */
function admin(): User
{
    return User::factory()->create(['role' => UserRole::Admin->value]);
}

function notebookFor(Solution ...$solutions): Notebook
{
    $notebook = Notebook::factory()->create();
    $notebook->solutions()->attach(collect($solutions)->pluck('id')->all());

    return $notebook;
}
