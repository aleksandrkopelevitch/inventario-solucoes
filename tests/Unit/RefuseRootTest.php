<?php

/*
| The guard `artisan` runs before anything else (bootstrap/refuse-root.php).
| Being root cannot be faked in a test, so it is called with the numbers.
*/

function refuseRoot(int $euid, int $folderOwner, array $argv = ['artisan', 'config:cache']): ?string
{
    return (require __DIR__ . '/../../bootstrap/refuse-root.php')($euid, $folderOwner, 'www-data', $argv);
}

it('refuses root on a folder another user owns, and says what to type instead', function () {
    $message = refuseRoot(0, 33);

    expect($message)
        ->toContain('Refusing to run artisan as root: www-data owns this folder.')
        ->toContain('would belong to root and the app could not')
        ->toContain('root would be running code www-data can change.')
        ->toContain('    sudo -u www-data php artisan config:cache' . "\n");
});

it('runs for the folder owner, for any other user, and for root on a folder of its own', function (int $euid, int $folderOwner) {
    expect(refuseRoot($euid, $folderOwner))->toBeNull();
})->with([
    'the owner'                   => [33, 33],
    'another user'                => [501, 33],
    'root on a root-owned folder' => [0, 0],
]);

it('repeats the arguments so the suggestion can be pasted as is', function () {
    $message = refuseRoot(0, 33, ['artisan', 'gitbook:import', '--space=abc', '--notebook=Dados • GCP', "it's"]);

    expect($message)->toContain(
        "sudo -u www-data php artisan gitbook:import --space=abc '--notebook=Dados • GCP' 'it'\\''s'\n",
    );
});

it('suggests plain artisan when called without a command', function () {
    expect(refuseRoot(0, 33, ['artisan']))->toContain("    sudo -u www-data php artisan\n");
});

it('is the first thing artisan does, before the autoloader', function () {
    $artisan = file_get_contents(__DIR__ . '/../../artisan');
    $guard = strpos($artisan, "require __DIR__.'/bootstrap/refuse-root.php'");
    $autoloader = strpos($artisan, "require __DIR__.'/vendor/autoload.php'");

    expect($guard)->toBeInt()
        ->and($autoloader)->toBeInt()
        ->and($guard)->toBeLessThan($autoloader)
        ->and($artisan)->toContain('posix_geteuid()');
});
