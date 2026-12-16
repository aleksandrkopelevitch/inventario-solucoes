<?php

/*
| The PPR structure (ppr/rules, ppr/processes, ppr/progress) is read by four
| agents through generated files and links. The ppr tool's check refuses what
| would make one of them read something stale, or nothing at all: a glob that
| resolves to no file, a generated copy older than its rule, a broken link, a
| skill whose name is not its folder. See ppr/processes/maintain-ppr.
|
| The check is ppr/processes/maintain-ppr/scripts/ppr.mjs: Node, no
| dependencies, no network.
*/

it('keeps every agent\'s view of ppr/ in sync with the canonical files', function () {
    $root = dirname(__DIR__, 2);

    exec('cd ' . escapeshellarg($root) . ' && node ppr/processes/maintain-ppr/scripts/ppr.mjs check 2>&1', $output, $status);

    expect($status)->toBe(0, implode("\n", $output));
});
