<?php

/*
| The PPR structure (ppr/rules, ppr/processes, ppr/progress) is read by three
| agents through generated files and links. The ppr tool's check refuses what
| would make one of them read something stale, or nothing at all: a glob that
| resolves to no file, a generated copy older than its rule, a broken link, a
| skill whose name is not its folder. See ppr/processes/maintain-ppr.
|
| The tool is the `command` in ppr/config.json (npx, pinned to a version), or a
| local clone when PPR_BIN points at its bin/ppr.js — same check, no network.
*/

it('keeps every agent\'s view of ppr/ in sync with the canonical files', function () {
    $root = dirname(__DIR__, 2);
    $bin = getenv('PPR_BIN');
    $command = $bin
        ? 'node ' . escapeshellarg($bin)
        : json_decode((string) file_get_contents("$root/ppr/config.json"), true, flags: JSON_THROW_ON_ERROR)['command'];

    exec("$command check --root " . escapeshellarg($root) . ' 2>&1', $output, $status);

    expect($status)->toBe(0, implode("\n", $output));
});
