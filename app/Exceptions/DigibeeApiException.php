<?php

namespace App\Exceptions;

use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * A Digibee platform API call that didn't answer with something usable.
 *
 * Self-contained, for the same reason GitbookApiException is (see AGENTS.md
 * § Error Handling): the consumers are artisan commands, the Split Fiscal sync
 * and the MCP log tools, and what a human can act on is "the session expired",
 * not `ClientException: 403`.
 *
 * The messages carry one extra burden this app's other API exception does not.
 * Every route here is UNDOCUMENTED — Digibee publishes no Monitor API, and the
 * "Digibee APIs" beta product covers the Pipeline Metrics API only — so a 404
 * is genuinely ambiguous: a wrong path, a renamed route, or a realm that never
 * had it. Saying so is the difference between somebody fixing a typo and
 * somebody abandoning a feature that works.
 */
class DigibeeApiException extends RuntimeException
{
    public static function nonJsonBody(string $method, string $path, int $status): self
    {
        return new self(
            "{$method} {$path} answered {$status} with a body that is not JSON. These routes are "
            . 'undocumented, so this usually means a gateway or login page answered instead of the API.'
        );
    }

    public static function monitorSessionMissing(): self
    {
        return new self(
            'No Digibee web session captured yet (or it expired — the platform grants ~24h). '
            . 'Run `php artisan digibee:monitor:login` and sign in through the identity provider in the window it opens.'
        );
    }

    /**
     * The interactive session can delete production deployments, so the only
     * thing standing between it and a write is this list. Refused rather than
     * attempted: an unlisted route is a bug in the caller, never a request to
     * forward.
     */
    public static function refusedMonitorRoute(string $method, string $path): self
    {
        return new self(
            "Refusing {$method} {$path}: the Monitor client only calls the read routes it lists. "
            . 'It carries a person\'s whole session, so a route is added to that list by editing the client, not by passing it in.'
        );
    }

    public static function refusedMonitorOnServer(): self
    {
        return new self(
            'Refusing to read Digibee logs here: this uses a person\'s interactive session, which may never '
            . 'leave their workstation (AGENTS.md: the credential does not travel).'
        );
    }

    public static function fromResponse(string $method, string $path, Response $response): self
    {
        $status = $response->status();

        $hint = match ($status) {
            401     => 'the JWT is invalid or expired — digibeectl session tokens are short-lived, so re-authenticate and retry',
            403     => 'authenticated, but this credential lacks the permission for that operation (see the permissions column in Digibee\'s digibeectl operations table)',
            404     => 'route not found — and since none of these routes are published, that can equally mean a wrong path, a renamed route, or a realm without the feature',
            405     => 'the route exists but not for this verb, which usually means the write path is spelled differently',
            429     => 'rate-limited by the platform; wait and retry',
            default => 'unexpected status',
        };

        $detail = $response->json('message')
            ?? $response->json('error.message')
            ?? str($response->body())->limit(200)->value();

        return new self("{$method} {$path} answered {$status} ({$hint}): {$detail}");
    }
}
