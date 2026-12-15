<?php

/*
| The PPR structure (ppr/rules, ppr/processes, ppr/progress) is read by three
| agents through generated files and links. `ppr/sync.php --check` refuses
| what would make one of them read something stale, or nothing at all: a glob
| that resolves to no file, a generated copy older than its rule, a broken
| link, a skill whose name is not its folder. See ppr/processes/maintain-ppr.
*/

it('keeps every agent\'s view of ppr/ in sync with the canonical files', function () {
    $root = dirname(__DIR__, 2);

    exec(PHP_BINARY . ' ' . escapeshellarg("$root/ppr/sync.php") . ' --check 2>&1', $output, $status);

    expect($status)->toBe(0, implode("\n", $output));
});
