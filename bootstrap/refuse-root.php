<?php

/*
|--------------------------------------------------------------------------
| Root does not run this app's artisan
|--------------------------------------------------------------------------
|
| On the server the app's folder belongs to the user php-fpm runs as, who can
| rewrite every file in it, so root running `php artisan` executes code that
| user controls (README, "O root fica fora da pasta do app"). The deploy and the
| scheduler already run as that user; this catches the command typed by hand,
| and says which one to type instead.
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

    return "Refusing to run artisan as root: this folder belongs to {$ownerName}, and root\n"
        . "would run code {$ownerName} can rewrite. Run it as {$ownerName} instead:\n\n"
        . "    {$command}\n";
};
