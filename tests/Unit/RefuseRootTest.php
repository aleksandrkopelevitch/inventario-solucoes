<?php

/*
| The guard `artisan` runs before anything else (bootstrap/refuse-root.php).
| Being root cannot be faked in a test, so it is called with the numbers.
*/

/** $folder and $cache are the uids owning the app folder and bootstrap/cache. */
function refuseRoot(int $euid, int $folder, int $cache, array $argv = ['artisan', 'config:cache']): ?string
{
    $names = [0 => 'root', 33 => 'www-data', 501 => 'aleksandr'];

    return (require __DIR__ . '/../../bootstrap/refuse-root.php')($euid, [$folder => $names[$folder], $cache => $names[$cache]], $argv);
}

it('refuses root when the app is another user\'s, and says what to type instead', function (int $folder, int $cache) {
    $message = refuseRoot(0, $folder, $cache);

    expect($message)
        ->toContain('Refusing to run artisan as root: this app runs as www-data.')
        ->toContain('would belong to root and the app could not')
        ->toContain('root would be running code www-data can change.')
        ->toContain('    sudo -u www-data php artisan config:cache' . "\n");
})->with([
    'the whole folder is www-data\'s'                     => [33, 33],
    'the code is root\'s, bootstrap/cache is www-data\'s' => [0, 33],
]);

it('runs for the owner, for any other user, and for root when everything is root\'s', function (int $euid, int $folder, int $cache) {
    expect(refuseRoot($euid, $folder, $cache))->toBeNull();
})->with([
    'the owner'                    => [33, 33, 33],
    'another user'                 => [501, 33, 33],
    'the app user on root\'s code' => [33, 0, 33],
    'root, all root\'s'            => [0, 0, 0],
]);

it('repeats the arguments so the suggestion can be pasted as is', function () {
    $message = refuseRoot(0, 33, 33, ['artisan', 'gitbook:import', '--space=abc', '--notebook=Dados • GCP', "it's"]);

    expect($message)->toContain(
        "sudo -u www-data php artisan gitbook:import --space=abc '--notebook=Dados • GCP' 'it'\\''s'\n",
    );
});

it('suggests plain artisan when called without a command', function () {
    expect(refuseRoot(0, 33, 33, ['artisan']))->toContain("    sudo -u www-data php artisan\n");
});

it('is the first thing artisan does, before the autoloader', function () {
    $artisan = file_get_contents(__DIR__ . '/../../artisan');
    $guard = strpos($artisan, "require __DIR__.'/bootstrap/refuse-root.php'");
    $autoloader = strpos($artisan, "require __DIR__.'/vendor/autoload.php'");

    expect($guard)->toBeInt()
        ->and($autoloader)->toBeInt()
        ->and($guard)->toBeLessThan($autoloader)
        ->and($artisan)->toContain('posix_geteuid()')
        ->and($artisan)->toContain("foreach ([__DIR__, __DIR__.'/bootstrap/cache'] as \$path)");
});
