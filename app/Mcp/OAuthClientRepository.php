<?php

namespace App\Mcp;

use Illuminate\Support\Str;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;

/**
 * Passport's client lookup, minus the 500 on an id that cannot be a client.
 *
 * Client ids are uuids (`oauth_clients.id` is a Postgres `uuid` column), and
 * `client_id` arrives straight from the query string of `/oauth/authorize` and
 * the body of `/oauth/token`. Passport hands it to `find()` as is, so
 * `?client_id=x` reached Postgres as `where id = 'x'`, which it refuses with
 * `invalid input syntax for type uuid` — a 500 for anybody typing the URL
 * (seen 2026-11-29). An id that is not a uuid is simply not a client, and
 * answering null lets league/oauth2-server say `invalid_client` like it does
 * for any other unknown one.
 *
 * Bound over Passport's class in `AppServiceProvider::register()`, the same way
 * `McpScopeRepository` is.
 */
class OAuthClientRepository extends ClientRepository
{
    public function find(string|int $id): ?Client
    {
        return Str::isUuid((string) $id) ? parent::find($id) : null;
    }
}
