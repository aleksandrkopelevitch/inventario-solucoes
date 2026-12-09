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
| It guards against a mistake, not against an intruder, who can rewrite this
| file too. A folder that root owns (a container, a CI checkout) is not
| refused: there nobody else could have written to it.
|
| Called by `artisan` before the autoloader, so it uses nothing but PHP. Kept
| apart from it so a test can call it without being root.
|
*/

/**
 * @param  list<string>  $argv  the arguments artisan was called with, script first
 * @return string|null what to print instead of running, or null to run
 */
return static function (int $euid, int $folderOwner, string $ownerName, array $argv): ?string {
    if ($euid !== 0 || $folderOwner === 0) {
        return null;
    }

    $arguments = array_map(
        fn (string $argument) => preg_match('#^[\w:=.,/@%+-]+$#', $argument) ? $argument : escapeshellarg($argument),
        array_slice($argv, 1),
    );

    $command = trim('sudo -u ' . $ownerName . ' php artisan ' . implode(' ', $arguments));

    return "Refusing to run artisan as root: {$ownerName} owns this folder. As root, the files\n"
        . "this command writes (logs, caches) would belong to root and the app could not\n"
        . "change them, and root would be running code {$ownerName} can change.\n"
        . "Run it as {$ownerName} instead:\n\n"
        . "    {$command}\n";
};
