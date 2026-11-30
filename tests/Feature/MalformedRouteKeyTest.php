<?php

use App\Mcp\OAuthClientRepository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;

uses(LazilyRefreshDatabase::class);

/*
| A URL segment that cannot be a key. The suite runs on SQLite, which compares
| 'settings' with an integer and simply finds nothing — the 500 only happens on
| Postgres, which refuses the comparison. So the Postgres error is THROWN here,
| from a model's binding, with the SQLSTATE production logged on 2026-11-29.
*/

/** PDO reports the SQLSTATE as a STRING code, which the constructor cannot take. */
class SqlStatePdoException extends PDOException
{
    public function __construct(string $sqlState)
    {
        parent::__construct("SQLSTATE[{$sqlState}]: simulated");
        $this->code = $sqlState;
    }
}

/** A model whose route binding fails the way Postgres does. */
class MalformedKeyStub extends Model
{
    public static string $sqlState = '22P02';

    public function resolveRouteBinding($value, $field = null)
    {
        throw new QueryException('pgsql', 'select * from "things" where "id" = ?', [$value], new SqlStatePdoException(self::$sqlState));
    }
}

beforeEach(function () {
    Route::middleware('web')->get('/__malformed-key/{thing}', fn (MalformedKeyStub $thing) => 'found');
});

it('answers 404 when the database cannot compare the segment with the key', function (string $sqlState) {
    MalformedKeyStub::$sqlState = $sqlState;

    $this->get('/__malformed-key/settings')->assertNotFound();
    $this->getJson('/__malformed-key/settings')->assertNotFound();
})->with([
    'invalid text representation (bigint, uuid)' => '22P02',
    'numeric value out of range'                 => '22003',
]);

it('still answers 500 for any other database failure during binding', function () {
    MalformedKeyStub::$sqlState = '42P01'; // undefined_table: a real bug, not a bad URL

    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/__malformed-key/1'))->toThrow(QueryException::class);
});

it('looks up an OAuth client only when the id can be one', function () {
    $repository = app(ClientRepository::class);
    expect($repository)->toBeInstanceOf(OAuthClientRepository::class);

    DB::enableQueryLog();
    expect($repository->find('x'))->toBeNull()
        ->and($repository->findActive('settings'))->toBeNull()
        ->and(DB::getQueryLog())->toBeEmpty();

    $client = $repository->createAuthorizationCodeGrantClient('Claude', ['https://claude.ai/cb'], false);
    expect(Str::isUuid($client->getKey()))->toBeTrue()
        ->and(app(ClientRepository::class)->find($client->getKey())?->getKey())->toBe($client->getKey());
});

it('answers an unknown client_id on the authorize screen without a 500', function () {
    expect($this->get('/oauth/authorize?client_id=x&response_type=code')->getStatusCode())->toBeLessThan(500);
});
