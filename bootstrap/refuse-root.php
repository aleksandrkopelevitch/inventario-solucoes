<?php

/*
|--------------------------------------------------------------------------
| Root does not run this app's artisan
|--------------------------------------------------------------------------
|
| On the server the app's folder belongs to the user php-fpm runs as, who can
| rewrite every file in it, so root running `php artisan` executes code that
| user controls (README, "O root fica fora da pasta do app"); and whatever it
| writes (the day's log, the caches) would be root's, which the app can no
| longer change. The deploy and the scheduler already run as that user; this
| catches the command typed by hand, and says which one to type instead.
|
| Two places are asked, because two layouts exist: here the whole folder is
| the app user's, while a deploy that keeps the code root's still leaves
| bootstrap/cache to the app user, and artisan executes the PHP files in it
| before any command runs. Either one belonging to another user is a refusal.
| Both root's (a container, a CI checkout) is not: nobody else could have
| written there.
|
| It guards against a mistake, not against an intruder, who can rewrite this
| file too.
|
| Called by `artisan` before the autoloader, so it uses nothing but PHP. Kept
| apart from it so a test can call it without being root.
|
*/

/**
 * @param  array<int, string>  $owners  uid => name of who owns the folder and bootstrap/cache
 * @param  list<string>  $argv  the arguments artisan was called with, script first
 * @return string|null what to print instead of running, or null to run
 */
return static function (int $euid, array $owners, array $argv): ?string {
    unset($owners[0]);

    if ($euid !== 0 || $owners === []) {
        return null;
    }

    $ownerName = reset($owners);

    $arguments = array_map(
        fn (string $argument) => preg_match('#^[\w:=.,/@%+-]+$#', $argument) ? $argument : escapeshellarg($argument),
        array_slice($argv, 1),
    );

    $command = trim('sudo -u ' . $ownerName . ' php artisan ' . implode(' ', $arguments));

    return "Refusing to run artisan as root: this app runs as {$ownerName}. As root, the files\n"
        . "this command writes (logs, caches) would belong to root and the app could not\n"
        . "change them, and root would be running code {$ownerName} can change.\n"
        . "Run it as {$ownerName} instead:\n\n"
        . "    {$command}\n";
};
