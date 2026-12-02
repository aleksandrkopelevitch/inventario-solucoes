<?php

namespace App\Providers;

use App\Contracts\GitbookSource;
use App\Mcp\Actor;
use App\Mcp\McpScopeRepository;
use App\Mcp\OAuth;
use App\Mcp\OAuthClientRepository;
use App\Support\Digibee\DigibeeAuthResolver;
use App\Support\Documentation\PageTextSql;
use App\Support\Fold;
use App\Support\Gitbook\GitbookClient;
use App\Support\Gitbook\TransientHttpFailure;
use Carbon\Carbon;
use Closure;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Bridge\ScopeRepository as PassportScopeRepository;
use Laravel\Passport\ClientRepository as PassportClientRepository;
use Laravel\Passport\Passport;
use SocialiteProviders\Azure\Provider as AzureProvider;
use SocialiteProviders\Manager\SocialiteWasCalled;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Passport ships the device authorization grant ON, which registers
        // three routes and expects an `oauth_device_codes` table and two views
        // this app has neither of. It is the grant for a TV or a CLI with no
        // browser; every MCP client here has one. Turned off in `register()`
        // rather than in `boot()` because Passport registers those routes in
        // its own `boot()`, which runs first.
        Passport::$deviceCodeGrantEnabled = false;

        // Stated, not assumed: with inherited scopes on, Passport reads
        // `mcp:write` as a CHILD of `mcp`, and every read-only connection
        // would pass `tokenCan('mcp:write')`. It is off by default; this line
        // is what keeps somebody from turning it on without seeing why not.
        Passport::$withInheritedScopes = false;

        // `mcp:write` is never granted to an account that is an Editor of no
        // module — at issue and on every refresh (App\Mcp\McpScopeRepository).
        // Passport resolves its repository through the container, so a binding
        // over its own class is the whole hook.
        $this->app->bind(PassportScopeRepository::class, McpScopeRepository::class);

        // A `client_id` that is not a uuid is not a client — rather than a
        // Postgres error on `oauth_clients.id` (App\Mcp\OAuthClientRepository).
        // A singleton, like Passport's own registration it replaces: `find()`
        // memoizes per instance.
        $this->app->singleton(PassportClientRepository::class, OAuthClientRepository::class);

        // A GitBook import reads through `GitbookSource`, and the live API is
        // the default answer. `gitbook:restore` rebinds this to an open
        // `GitbookArchive` before resolving the import, which is the entire
        // mechanism behind restoring offline — see that command.
        $this->app->bind(GitbookSource::class, GitbookClient::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Carbon::setLocale(config('app.locale'));
        Model::shouldBeStrict(! $this->app->isProduction());

        $this->bootSearchFolding();
        $this->bootMalformedRouteKeys();
        $this->bootEntraSocialite();
        $this->bootMcpRateLimiter();
        $this->bootPassport();

        // GitBook's REST API — the only external HTTP service this app talks
        // to (read-only, `php artisan gitbook:import`). Explicit timeouts, as
        // a macro client so every caller inherits them; `acceptJson()` is what
        // makes an error answer arrive as JSON we can quote back to the user.
        Http::macro('gitbook', fn () => Http::baseUrl((string) config('services.gitbook.url'))
            ->withToken((string) config('services.gitbook.token'))
            ->timeout((int) config('services.gitbook.timeout'))
            ->connectTimeout(5)
            ->acceptJson()
            ->retry(
                (int) config('services.gitbook.retries'),
                (int) config('services.gitbook.retry_sleep'),
                fn (Throwable $e) => TransientHttpFailure::matches($e),
                // `throw: false` is load-bearing, not a preference: `retry()`
                // otherwise throws a raw RequestException the moment a response
                // fails, which jumps straight over GitbookClient's own
                // `$response->failed()` check — and with it every operator-facing
                // message GitbookApiException authors ("the token has no access
                // to this space", "check the id against --list"). Returning the
                // failed response keeps that mapping the single way an API error
                // reaches the user. A ConnectionException still propagates:
                // there is no response to return, and the command catches it.
                throw: false,
            ));

        // The same transport for a GitBook CDN asset — deliberately WITHOUT the
        // token: an asset lives on a different host, and sending the bearer
        // there would hand our credential to a third party.
        Http::macro('gitbookAsset', fn () => Http::timeout((int) config('services.gitbook.timeout'))
            ->connectTimeout(5)
            ->retry(
                (int) config('services.gitbook.retries'),
                (int) config('services.gitbook.retry_sleep'),
                fn (Throwable $e) => TransientHttpFailure::matches($e),
                // Same reason as above: GitbookAssetImporter reads
                // `$response->failed()` to record WHICH asset stayed behind and
                // why, instead of one exception ending the page's import.
                throw: false,
            ));

        // Digibee's published documentation. A SECOND external service, which
        // makes the note above ("the only one") no longer true — and it is
        // deliberately a different macro rather than a parameter on the GitBook
        // one: docs.digibee.com is GitBook-hosted, but it is somebody else's
        // space and we reach it as an anonymous reader over plain HTTP. Sending
        // our organization's bearer token there would hand our credential to a
        // third party, exactly what `gitbookAsset` above exists to avoid.
        Http::macro('digibeeDocs', fn () => Http::baseUrl((string) config('services.digibee.docs_url'))
            ->timeout((int) config('services.digibee.docs_timeout'))
            ->connectTimeout(5)
            ->retry(
                (int) config('services.digibee.docs_retries'),
                (int) config('services.digibee.docs_retry_sleep'),
                fn (Throwable $e) => TransientHttpFailure::matches($e),
                // Same reason as the two above: SyncDigibeeDocs reads
                // `$response->failed()` to record WHICH page stayed behind, so
                // one 404 in a 581-page corpus is a line in the report rather
                // than the end of the sync.
                throw: false,
            ));

        // Digibee's PLATFORM api — a third external service, and the only one
        // this app authenticates against with a credential that can change
        // something. Deliberately a macro like the two above so every caller
        // inherits the timeouts and the auth headers, but the configuration
        // comes from DigibeeAuthResolver rather than straight from config():
        // on a workstation the session lives in digibeectl's own file, and the
        // resolver is what reads it.
        //
        // The closure delegates by IMPORTED CLASS NAME on purpose. A
        // Http::macro closure is rebound to the PendingRequest
        // (Macroable::__call does `bindTo($this, static::class)`), so `self::`
        // and `static::` inside it resolve to PendingRequest and die with
        // "Method PendingRequest::x does not exist" on a line that looks
        // perfectly correct — see AGENTS.md § HTTP Client. `use` statements are
        // resolved at compile time and are immune.
        Http::macro('digibeeDesign', fn (bool $repeatable = true) => app(DigibeeAuthResolver::class)->pendingRequest($repeatable));
    }

    /**
     * SQLSTATEs Postgres answers when a route segment cannot even be COMPARED
     * with the key column: `22P02` (`/flowspec/settings` against a bigint, a
     * word against a uuid) and `22003` (a number past bigint's range).
     */
    public const MALFORMED_KEY_SQLSTATES = ['22P02', '22003'];

    /**
     * A route segment that cannot be a key is a 404, not a 500.
     *
     * Implicit binding hands the segment to `where id = ?` untouched. SQLite
     * (the test suite) compares `'settings'` with an integer and finds nothing;
     * Postgres refuses the comparison itself, so on 2026-11-29 four guessed
     * paths under `/flowspec/` answered 500 and logged an ERROR each. Catching it
     * HERE — around implicit binding and nothing else — is narrower than a
     * render callback for `QueryException`, which would also turn a real bug in
     * a controller's own query into a quiet 404, and it needs no `whereNumber()`
     * on each of the thirty-odd parameters, which a new route would forget.
     */
    private function bootMalformedRouteKeys(): void
    {
        $this->app->make(Router::class)->substituteImplicitBindingsUsing(
            function ($container, $route, Closure $default) {
                try {
                    return $default();
                } catch (QueryException $e) {
                    if (in_array((string) $e->getCode(), self::MALFORMED_KEY_SQLSTATES, true)) {
                        throw new NotFoundHttpException(previous: $e);
                    }

                    throw $e;
                }
            },
        );
    }

    /**
     * Everything that makes a search box forgiving about case and accents.
     *
     * `whereFolded` / `orWhereFolded` are the ONE way this app asks "does this
     * column contain what the person typed" (and `whereFoldedIs` the one way it
     * asks "is it exactly this"). They fold both sides to lowercase
     * ASCII (see App\Support\Fold) rather than leaning on the database's
     * collation, because the answer differed by driver: the same
     * `where(..., 'like', "%$term%")` was case-insensitive while this app ran
     * on SQLite and case-sensitive the day it moved to Postgres, and nothing
     * in the suite could say so — the suite still runs on SQLite.
     *
     * They are macros on the QUERY builder, not the Eloquent one: Eloquent
     * forwards an unknown method to it, so one registration serves
     * `Solution::whereFolded(...)`, a `whereHas` closure, and a raw
     * `DB::table(...)` alike. And they are NOT named `whereLike` — Laravel has
     * its own, which handles case and not accents; a macro can never shadow a
     * real method, so that name would simply be dead code.
     */
    /**
     * The MCP endpoint's rate limit, keyed by the TOKEN rather than by the IP.
     *
     * The IP is the wrong key here and would be wrong in both directions: every
     * request from a given chat product arrives from that product's egress
     * range, so two unrelated tokens share a bucket, while one token used from a
     * laptop and from a phone gets two. The token is the thing being spent.
     *
     * The fallback to the IP covers requests that never reached
     * `AuthenticateMcpRequest` — a wrong or absent credential — which is exactly
     * the traffic worth limiting by origin: without it, guessing tokens is
     * unthrottled.
     *
     * 120/minute is generous on purpose. A model exploring the catalog makes a
     * burst of calls to answer one question, and a limit tuned to a human's
     * clicking rate would break the ordinary case while doing nothing about the
     * one it is here for.
     */
    private function bootMcpRateLimiter(): void
    {
        RateLimiter::for('mcp', fn (Request $request) => Limit::perMinute(120)->by(
            ($request->attributes->get('mcp_actor') instanceof Actor)
                ? $request->attributes->get('mcp_actor')->rateLimitKey()
                : 'mcp-ip:' . $request->ip(),
        ));

        // Client registration is open by necessity (RFC 7591 — the caller has no
        // credential yet), so it is the one MCP route a stranger can reach. The
        // allowlist in `config/mcp.php` decides what a registration may DO; this
        // decides how many rows one origin may create. Ten a minute is far above
        // a real client, which registers once per person per product and then
        // holds the id forever.
        RateLimiter::for('mcp-register', fn (Request $request) => Limit::perMinute(10)->by((string) $request->ip()));

        // The "Logs Digibee" screen: every search reaches Digibee as the one
        // account whose session the server holds, so one person's burst is
        // that account's burst. The `/mcp` tools hold the same line in
        // App\Mcp\Tools\Digibee\DigibeeLogTool::PER_MINUTE.
        RateLimiter::for('digibee-logs', fn (Request $request) => Limit::perMinute(20)->by('digibee-logs-user:' . $request->user()?->getKey())
            ->response(fn () => response()->json(['type' => 'warning', 'message' => 'Muitas buscas nos logs da Digibee em pouco tempo. Espere um minuto.'], 429)));

        // "Atualizar agora" on the Split Fiscal dashboard. The real guard is the
        // GLOBAL ten-second cooldown (RefreshSplitFiscalBoard) — this only keeps
        // one client from hammering a button that is answering "aguarde". By
        // account inside, by IP on the magic link.
        RateLimiter::for('split-fiscal-refresh', fn (Request $request) => Limit::perMinute(6)->by(
            $request->user() ? 'split-fiscal-user:' . $request->user()->getKey() : 'split-fiscal-ip:' . $request->ip(),
        )->response(fn () => response()->json(['type' => 'warning', 'message' => 'Muitas atualizações em pouco tempo. Espere um minuto — o painel também se atualiza sozinho a cada 5 minutos.'], 429)));
    }

    /**
     * Passport, configured for the ONE thing it does here: letting a person
     * connect an MCP client by signing in.
     *
     * No personal access tokens, no password grant, no implicit grant, no
     * device grant (see `register()`), no client management API — Passport's
     * JSON routes for that are off by default and stay off. What is left is the
     * authorization code grant with PKCE, which is what the MCP spec requires
     * and all any connector uses.
     *
     * **Two scopes, and only one of them is a permission.** `mcp` is a label:
     * what a connection READS is decided from the account's module levels, per
     * request, by `App\Mcp\Actor`. `mcp:write` is the person's consent to have
     * their client create and edit records in their name — ANDed with their
     * Editor level, and never issued to an account that is an Editor nowhere
     * (see App\Mcp\OAuth).
     *
     * The lifetimes are short on the access token and long on the refresh token
     * on purpose: revoking someone's access means deleting their refresh token,
     * and everything still valid after that is bounded by the access token's own
     * week. A year-long access token would be a credential nobody can call back.
     */
    private function bootPassport(): void
    {
        Passport::tokensCan([
            OAuth::SCOPE       => OAuth::SCOPE_DESCRIPTION,
            OAuth::WRITE_SCOPE => OAuth::WRITE_SCOPE_DESCRIPTION,
        ]);
        Passport::setDefaultScope(OAuth::SCOPE);

        Passport::tokensExpireIn(now()->addWeek());
        Passport::refreshTokensExpireIn(now()->addMonths(6));

        // The consent screen. Passport ships none, and the default would be a
        // 500 the first time somebody clicks "Connect".
        //
        // A closure so the screen can say whether this connection will WRITE:
        // only when the client asked for `mcp:write` and the account may hold
        // it — the same rule McpScopeRepository applies when the code is
        // issued, so the screen never promises what the token will not carry.
        Passport::authorizationView(function (array $parameters) {
            $user = $parameters['user'];
            $writes = collect($parameters['scopes'])->contains(fn ($scope) => $scope->id === OAuth::WRITE_SCOPE)
                && McpScopeRepository::mayWrite($user);

            return response()->view('mcp.authorize', $parameters + [
                'writes'          => $writes,
                'writableModules' => $writes ? McpScopeRepository::writableModules($user) : [],
            ]);
        });
    }

    /**
     * Registers the `azure` Socialite driver (Microsoft Entra ID).
     *
     * SocialiteProviders' packages hook themselves up by LISTENING for
     * `SocialiteWasCalled` rather than by registering a driver — so without
     * this line `Socialite::driver('azure')` throws "Driver [azure] not
     * supported", at the moment somebody presses the login button and nowhere
     * earlier.
     *
     * Registered unconditionally, even when SSO is switched off: the listener
     * only teaches Socialite a name, and every route that could use it already
     * refuses through `EntraSso::configured()`. Making the registration
     * conditional would mean a `.env` change that only takes effect after a
     * cache clear, which is the wrong kind of surprise for a login.
     */
    private function bootEntraSocialite(): void
    {
        Event::listen(function (SocialiteWasCalled $event) {
            $event->extendSocialite('azure', AzureProvider::class);
        });
    }

    private function bootSearchFolding(): void
    {
        // SQLite has no `translate()` and an ASCII-only `lower()`, so the
        // folding is registered on the connection as a real SQL function. On
        // every other driver this is a no-op.
        Event::listen(function (ConnectionEstablished $event) {
            Fold::registerOn($event->connection);
            // Same mechanism for `md5()`, which SQLite also lacks: the
            // documentation tree hashes each page's text in SQL rather than
            // hydrating the corpus to hash it in PHP.
            PageTextSql::registerOn($event->connection);
        });

        Builder::macro('whereFolded', function (string $column, ?string $term, string $boolean = 'and') {
            /** @var Builder $this */
            if ($term === null || trim($term) === '') {
                return $this;
            }

            return $this->whereRaw(
                Fold::expression($column, $this->getConnection()) . ' like ?' . Fold::ESCAPE_SQL,
                ['%' . Fold::term($term) . '%'],
                $boolean,
            );
        });

        Builder::macro('orWhereFolded', function (string $column, ?string $term) {
            /** @var Builder $this */
            return $this->whereFolded($column, $term, 'or');
        });

        // Folded EQUALITY, which is a different question from folded
        // containment and must not be spelled with the same macro. This one
        // asks "is this column THIS value, however it was capitalised" — the
        // shape identity matching needs: an e-mail typed `Admin@Leo…` on the
        // invite form is the same account as `admin@leo…` in the catalog, while
        // `whereFolded` would also match it inside `outro-admin@leo….com`.
        // Wildcards are the reason it can't just be `whereLike` without them
        // either: `_` is legal in an e-mail local part and is a LIKE wildcard,
        // so `a_b@x.com` would match `axb@x.com`.
        Builder::macro('whereFoldedIs', function (string $column, ?string $value, string $boolean = 'and') {
            /** @var Builder $this */
            if ($value === null || trim($value) === '') {
                return $this;
            }

            return $this->whereRaw(
                Fold::expression($column, $this->getConnection()) . ' = ?',
                [Fold::text($value)],
                $boolean,
            );
        });
    }
}
