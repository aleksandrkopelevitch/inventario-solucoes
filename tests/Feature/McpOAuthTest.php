<?php

use App\Enums\AccessLevel;
use App\Enums\AccessModule;
use App\Enums\UserRole;
use App\Mcp\OAuth;
use App\Mcp\ReachesOutside;
use App\Mcp\ToolRegistry;
use App\Mcp\Writes;
use App\Models\DocumentationPage;
use App\Models\McpToken;
use App\Models\Notebook;
use App\Models\Solution;
use App\Models\User;
use Illuminate\Auth\GuardHelpers;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

function oauthUser(UserRole $role = UserRole::Member): User
{
    return User::factory()->create(['role' => $role->value]);
}

/** One JSON-RPC message, sent as an account rather than as a token. */
function mcpAs(User $user, string $method, array $params = [])
{
    Passport::actingAs($user, [OAuth::SCOPE]);

    return test()->postJson(route('mcp.handle'), [
        'jsonrpc' => '2.0',
        'id'      => 1,
        'method'  => $method,
        'params'  => $params,
    ]);
}

/* ------------------------------------------------------------------ */
/*  Discovery — what a client reads before it has any credential */
/* ------------------------------------------------------------------ */

it('publishes both discovery documents, with and without the resource path', function () {
    // RFC 9728 tells a client holding `https://host/mcp` to ask for the
    // path-suffixed form; several shipping clients ask for the bare one and
    // report "could not connect" on a 404 rather than trying the other.
    foreach (['', 'mcp'] as $path) {
        $this->getJson(route('mcp.oauth.protected-resource', ['path' => $path]))
            ->assertOk()
            ->assertJsonPath('resource', route('mcp.handle'))
            ->assertJsonPath('authorization_servers.0', url('/'))
            ->assertJsonPath('scopes_supported.0', OAuth::SCOPE);

        $this->getJson(route('mcp.oauth.authorization-server', ['path' => $path]))
            ->assertOk()
            ->assertJsonPath('authorization_endpoint', route('passport.authorizations.authorize'))
            ->assertJsonPath('token_endpoint', route('passport.token'))
            ->assertJsonPath('registration_endpoint', route('mcp.oauth.register'))
            // PKCE, S256 only: `plain` lets anything that can see the request
            // mint the verifier, and every MCP client can hash.
            ->assertJsonPath('code_challenge_methods_supported.0', 'S256');
    }
});

/* ------------------------------------------------------------------ */
/*  Dynamic client registration */
/* ------------------------------------------------------------------ */

it('registers a client for an allowed redirect and refuses any other', function () {
    config(['mcp.redirect_origins' => ['https://claude.ai']]);

    $this->postJson(route('mcp.oauth.register'), [
        'client_name'   => 'Claude',
        'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'],
    ])
        ->assertCreated()
        ->assertJsonPath('token_endpoint_auth_method', 'none')
        ->assertJsonPath('scope', implode(' ', OAuth::SCOPES))
        ->assertJsonStructure(['client_id']);

    // Loopback is accepted with any port — a desktop client picks a free one at
    // runtime, so it cannot be written into the allowlist.
    $this->postJson(route('mcp.oauth.register'), ['redirect_uris' => ['http://localhost:57219/callback']])
        ->assertCreated();

    // The allowlist is the entire security of an endpoint that, by design,
    // anybody may call: without it, registering a client that redirects
    // somebody's authorization code elsewhere is a POST away.
    $this->postJson(route('mcp.oauth.register'), ['redirect_uris' => ['https://attacker.example/cb']])
        ->assertStatus(400)
        ->assertJsonPath('error', 'invalid_redirect_uri');
});

it('answers a malformed registration in the RFC 7591 shape, not the app shape', function () {
    // A connector dialog prints `error_description` and nothing else — the
    // app's own ValidationException envelope would reach the person as a blank
    // failure.
    $this->postJson(route('mcp.oauth.register'), [])
        ->assertStatus(400)
        ->assertJsonPath('error', 'invalid_client_metadata')
        ->assertJsonStructure(['error', 'error_description'])
        ->assertJsonMissingPath('errors');
});

/* ------------------------------------------------------------------ */
/*  The whole handshake, end to end */
/* ------------------------------------------------------------------ */

it('takes a client from registration to a working access token', function () {
    config(['mcp.redirect_origins' => ['https://claude.ai']]);

    $redirect = 'https://claude.ai/api/mcp/auth_callback';
    $clientId = $this->postJson(route('mcp.oauth.register'), [
        'client_name'   => 'Claude',
        'redirect_uris' => [$redirect],
    ])->assertCreated()->json('client_id');

    $verifier = str_repeat('a', 64);
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

    // The consent screen, as the person signing in sees it.
    $user = oauthUser(UserRole::Member);
    $authorize = $this->actingAs($user)->get(route('passport.authorizations.authorize', [
        'client_id'             => $clientId,
        'redirect_uri'          => $redirect,
        'response_type'         => 'code',
        'scope'                 => OAuth::SCOPE,
        'state'                 => 'xyz',
        'code_challenge'        => $challenge,
        'code_challenge_method' => 'S256',
    ]));

    $authorize->assertOk()->assertSee('Autorizar')->assertSee('Claude');

    $approved = $this->post(route('passport.authorizations.approve'), [
        'state'      => 'xyz',
        'client_id'  => $clientId,
        'auth_token' => session('authToken'),
    ]);

    $approved->assertRedirectContains($redirect);
    parse_str((string) parse_url($approved->headers->get('Location'), PHP_URL_QUERY), $query);
    expect($query)->toHaveKey('code');

    $token = $this->post(route('passport.token'), [
        'grant_type'    => 'authorization_code',
        'client_id'     => $clientId,
        'redirect_uri'  => $redirect,
        'code_verifier' => $verifier,
        'code'          => $query['code'],
    ])->assertOk()->json('access_token');

    // And the point of all of it: that string opens the MCP endpoint.
    $this->postJson(route('mcp.handle'), ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], [
        'Authorization' => 'Bearer ' . $token,
    ])->assertOk()->assertJsonPath('result.tools.0.name', 'search_solutions');
});

/* ------------------------------------------------------------------ */
/*  What a connection reaches — the app's own answer, per account */
/* ------------------------------------------------------------------ */

it('gives an account exactly what its role reaches in the app', function () {
    $all = collect(mcpAs(oauthUser(UserRole::Member), 'tools/list')->assertOk()->json('result.tools'))
        ->pluck('name');

    expect($all)->toContain('search_solutions', 'search_people', 'list_notebooks');

    // A brand-new account — what Entra SSO provisions — reads the modules it
    // gets by default, so its connection is shown every reading tool of those:
    // all of them but the writers and the tools of a module that starts at
    // None (the Digibee ones, Integrations). Counted from the registry, never
    // hard-coded (a new reader is not a bug).
    $fresh = collect(mcpAs(oauthUser(UserRole::Member), 'tools/list')->assertOk()->json('result.tools'));
    $readers = collect(app(ToolRegistry::class)->every())
        ->reject(fn ($tool) => $tool instanceof Writes
            || $tool instanceof ReachesOutside
            || $tool->module()?->defaultLevel() === AccessLevel::None);

    expect($fresh)->toHaveCount($readers->count());
});

it('keeps a minted token on the full read, since it is not a tier', function () {
    $plain = McpToken::mint('APLA')['plain'];

    $tools = collect($this->postJson(route('mcp.handle'), [
        'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list',
    ], ['Authorization' => 'Bearer ' . $plain])->assertOk()->json('result.tools'))->pluck('name');

    // Every READER — a token is a program and never writes (App\Mcp\Writes).
    expect($tools)->toHaveCount(count(array_filter(ToolRegistry::TOOLS, fn (string $tool) => ! is_subclass_of($tool, Writes::class))));
});

/* ------------------------------------------------------------------ */
/*  The connect screen */
/* ------------------------------------------------------------------ */

it('opens for every signed-in account, editor or not', function () {
    foreach ([oauthUser(UserRole::Admin), User::factory()->editor()->create(), oauthUser(UserRole::Member)] as $user) {
        $this->actingAs($user)->get(route('mcp.connect'))->assertOk()->assertSee(route('mcp.handle'));
    }

    auth()->logout();
    $this->get(route('mcp.connect'))->assertRedirect(route('login.create'));
});

it('offers the token screen only to an admin', function () {
    $this->actingAs(oauthUser(UserRole::Admin))->get(route('mcp.connect'))
        ->assertSee(route('mcp-tokens.index'));

    $this->actingAs(oauthUser(UserRole::Member))->get(route('mcp.connect'))
        ->assertDontSee(route('mcp-tokens.index'));
});

it('revokes one connection, and only the account own', function () {
    $user = oauthUser(UserRole::Member);
    $other = oauthUser(UserRole::Member);

    $client = app(ClientRepository::class)
        ->createAuthorizationCodeGrantClient('Claude', ['https://claude.ai/cb'], false);

    $token = Passport::token()->forceFill([
        'id'         => Str::random(40),
        'user_id'    => $user->getKey(),
        'client_id'  => $client->getKey(),
        'scopes'     => [OAuth::SCOPE],
        'revoked'    => false,
        'expires_at' => now()->addWeek(),
    ]);
    $token->save();

    // Somebody else's connection is NOT FOUND rather than refused — the lookup
    // goes through the account's own relation, which cannot be got wrong later.
    $this->actingAs($other)->deleteJson(route('mcp.connections.destroy', $token->getKey()))
        ->assertNotFound();

    $this->actingAs($user)->deleteJson(route('mcp.connections.destroy', $token->getKey()))
        ->assertOk()
        ->assertJsonPath('message', 'Conexão revogada.');

    expect($token->fresh()->revoked)->toBeTrue();
});

/* ------------------------------------------------------------------ */
/*  When the OAuth half is broken */
/* ------------------------------------------------------------------ */

it('still answers 401 when the guard itself cannot run', function () {
    // The production incident this test exists for: with Passport's signing keys
    // absent from the server, league/oauth2-server throws while merely looking at
    // the request, and the anonymous probe every connector sends came back 500.
    // A client reads a 500 as "not an MCP server" and gives up before it ever
    // sees the 401 that tells it where to sign in.
    Auth::extend('exploding', fn () => new class implements Guard
    {
        use GuardHelpers;

        public function user(): never
        {
            throw new LogicException('Invalid key supplied');
        }

        public function validate(array $credentials = []): bool
        {
            return false;
        }
    });
    config(['auth.guards.api.driver' => 'exploding']);

    $this->postJson(route('mcp.handle'), ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
        ->assertStatus(401)
        // And it still points at the metadata, which is the whole content of
        // that answer: "sign in over there".
        ->assertHeader('WWW-Authenticate', sprintf(
            'Bearer resource_metadata="%s", scope="mcp mcp:write", error="invalid_token"',
            route('mcp.oauth.protected-resource', ['path' => 'mcp']),
        ))
        ->assertJsonPath('error.code', -32001);
});

it('keeps the token half working while the OAuth half is broken', function () {
    // The two credentials are independent: a minted token is checked BEFORE the
    // guard is ever asked, so a missing key cannot take the programs down with it.
    Auth::extend('exploding2', fn () => new class implements Guard
    {
        use GuardHelpers;

        public function user(): never
        {
            throw new LogicException('Invalid key supplied');
        }

        public function validate(array $credentials = []): bool
        {
            return false;
        }
    });
    config(['auth.guards.api.driver' => 'exploding2']);

    $this->postJson(route('mcp.handle'), ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], [
        'Authorization' => 'Bearer ' . McpToken::mint('APLA')['plain'],
    ])->assertOk();
});

it('shows a person only the tools of the modules they read, and says so', function () {
    $user = User::factory()->create();
    $user->setAccessLevel(AccessModule::Catalog, AccessLevel::None);
    $user->save();

    $tools = collect(mcpAs($user, 'tools/list')->assertOk()->json('result.tools'))->pluck('name');

    expect($tools)->not->toContain('search_solutions')
        ->and($tools)->not->toContain('get_person')
        ->and($tools)->toContain('list_notebooks', 'search_documentation');

    mcpAs($user, 'tools/call', ['name' => 'search_solutions', 'arguments' => []])
        ->assertOk()
        ->assertJsonPath('error.code', -32602);

    expect(mcpAs($user, 'initialize')->json('result.instructions'))
        ->toContain('NÃO alcança: Soluções, Pessoas e Empresas');
});

it('leaves the documentation pages out of get_solution for a person who cannot read them', function () {
    // The pair is the catalog's; WHERE it is documented is the documentation
    // module's, and a connection closed there must not learn a page title.
    $solution = Solution::factory()->create(['slug' => 'skbridge', 'name' => 'SKBridge']);
    Solution::factory()->create(['slug' => 'erp', 'name' => 'ERP']);
    DocumentationPage::factory()->for(Notebook::factory()->create(['published_at' => now()]))->create([
        'title'         => 'Fluxo interno',
        'documentation' => "{% uml type=\"sequence\" title=\"Pedidos\" %}\n"
            . json_encode([
                'participants' => [
                    ['id' => 'a', 'label' => 'SKBridge', 'solution' => 'skbridge'],
                    ['id' => 'b', 'label' => 'ERP', 'solution' => 'erp'],
                ],
                'messages' => [['from' => 'a', 'to' => 'b', 'label' => 'pedido', 'kind' => 'sync']],
            ])
            . "\n{% enduml %}",
    ]);

    $catalogOnly = User::factory()->create(['role' => UserRole::Member->value, 'access' => [
        AccessModule::Catalog->value       => AccessLevel::Reader->value,
        AccessModule::Documentation->value => AccessLevel::None->value,
    ]]);
    $reader = oauthUser();

    $hidden = mcpAs($catalogOnly, 'tools/call', ['name' => 'get_solution', 'arguments' => ['slug' => 'skbridge']])->assertOk();
    $shown = mcpAs($reader, 'tools/call', ['name' => 'get_solution', 'arguments' => ['slug' => 'skbridge']])->assertOk();

    expect($hidden->json('result.content.0.text'))->toContain('"erp"')->not->toContain('Fluxo interno')
        ->and($shown->json('result.content.0.text'))->toContain('"erp"')->toContain('Fluxo interno');
});
