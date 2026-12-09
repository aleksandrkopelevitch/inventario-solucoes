<?php

/*
|--------------------------------------------------------------------------
| Root stays out of the app's folder
|--------------------------------------------------------------------------
|
| The deploy's SSH session is root, and www-data — php-fpm, the queue workers,
| the scheduler — can write the folder it deploys. Anything root runs, installs
| or writes there turns a break-in to the app into root on the machine at the
| next deploy (README, "Deploy"). Nothing about such a deploy looks wrong, and
| it works perfectly, which is why it is refused here and not in review.
|
| Ported from the akop-pro project's DeployScriptTest.
|
*/

const DEPLOY_CD = 'cd {{ $appDir }}';

/** The raw Envoy file. */
function envoyScript(): string
{
    return file_get_contents(base_path('Envoy.blade.php'));
}

/**
 * Each task's lines, without Blade comments, with backslash continuations
 * joined (a continued line is one command, and checking its tail on its own
 * would read file names as commands).
 *
 * @return array<string, list<string>>
 */
function envoyTasks(): array
{
    $script = preg_replace('/\{\{--.*?--\}\}/s', '', envoyScript());
    $script = preg_replace('/\\\\\n\s*/', ' ', $script);

    preg_match_all("/^@task\('([^']+)'.*?\)\n(.*?)^@endtask/ms", $script, $tasks, PREG_SET_ORDER);

    return collect($tasks)->mapWithKeys(fn (array $task) => [
        $task[1] => array_values(array_filter(array_map('trim', explode("\n", $task[2])))),
    ])->all();
}

/** Lines that start no process: messages, shell keywords, Blade directives. */
function isInertDeployLine(string $line): bool
{
    return (bool) preg_match('/^(echo "(?:[^"`$\\\\]|\$\w+)*"|fi|else|@\w+.*)$/', $line);
}

it('runs every command inside the app folder as www-data', function () {
    $checked = 0;

    foreach (envoyTasks() as $name => $lines) {
        if (! in_array(DEPLOY_CD, $lines, true)) {
            continue;
        }

        foreach ($lines as $line) {
            if ($line === DEPLOY_CD || isInertDeployLine($line)) {
                continue;
            }

            // A redirect is opened by the shell reading the line — root's.
            // Inside `sh -c '...'` run through $asApp it is www-data's. Quoted
            // text with no substitution in it is literal, `==>` included.
            $unquoted = preg_replace(["/'[^']*'/", '/"(?:[^"`$\\\\]|\$\w+)*"/', '#\d?>(/dev/null|&\d)#'], '', $line);
            expect($unquoted)->not->toMatch('/[<>`]/', "Task '{$name}' has root open a file in the app's folder: {$line}");

            foreach (preg_split('/\s*(?:&&|\|\||;(?! then$)|\|)\s*/', $line) as $command) {
                $asTheApp = preg_match('/^(if !? ?)?\{\{ \$(asApp|artisan|handOver) \}\}/', $command)
                    && ! str_contains($command, '$(');
                $captured = (bool) preg_match('/^\w+=\$\(\{\{ \$(asApp|artisan) \}\} [^$]*$/', $command);
                $variableTest = (bool) preg_match('/^(if )?\[ -n "\$\w+" \]$/', $command);
                $builtin = in_array($command, ['true', 'true)'], true) || isInertDeployLine($command);

                expect($asTheApp || $captured || $variableTest || $builtin)
                    ->toBeTrue("Task '{$name}' runs this as root inside the app's folder: {$command}");
                $checked++;
            }
        }
    }

    // A parser that stopped finding the tasks would pass with zero checks.
    expect($checked)->toBeGreaterThan(40);
});

it('hands the tree over first, before anything runs as www-data', function (string $task) {
    $lines = array_values(array_filter(envoyTasks()[$task], fn (string $line) => ! isInertDeployLine($line)));

    expect($lines[0])->toBe(DEPLOY_CD)
        ->and($lines[1])->toBe('{{ $handOver }}')
        ->and($lines[2])->toBe('{{ $artisan }} down --refresh=15 --retry=10');
})->with(['pull', 'rollback']);

it('changes ownership only through the hand-over, and never modes', function () {
    $bodies = implode("\n", array_merge(...array_values(envoyTasks())));

    expect($bodies)->not->toContain('chown')
        ->and($bodies)->not->toMatch('/chmod\s+-R/');
});

it('takes nothing from the app folder in a task that runs as root', function () {
    $tasks = envoyTasks();

    foreach ($tasks as $name => $lines) {
        if (in_array(DEPLOY_CD, $lines, true)) {
            continue;
        }

        $script = implode("\n", $lines);

        expect($script)->not->toContain('$appDir', "Task '{$name}' reads the app's folder as root.")
            ->and($script)->not->toContain('/var/www', "Task '{$name}' reads the app's folder as root.");
    }

    expect($tasks['supervisor'])->toContain('{{ $checkout }}')
        ->and($tasks['supervisor'])->toContain('install -m 0644 "$src/repo/deploy/supervisor/isol-queue.conf" /etc/supervisor/conf.d/isol-queue.conf');
});

it('fetches over HTTPS as www-data, and keeps the previous head readable when it is missing', function () {
    $pull = envoyTasks()['pull'];
    $setUrl = array_search('{{ $asApp }} git remote set-url origin {{ $repository }}', $pull, true);
    $fetch = array_search('{{ $asApp }} git fetch origin {{ $branch }}', $pull, true);

    expect($setUrl)->not->toBeFalse()
        ->and($fetch)->toBeGreaterThan($setUrl)
        ->and($pull)->toContain("{{ \$asApp }} sh -c 'git rev-parse HEAD > storage/framework/deploy-previous-head'")
        ->and(envoyTasks()['npm'])->toContain('PREVIOUS=$({{ $asApp }} cat storage/framework/deploy-previous-head 2>/dev/null || true)');
});

it('defines the shorthands the tasks rely on', function () {
    $script = envoyScript();

    expect($script)
        ->toContain("\$asApp = 'sudo -H -u www-data';")
        ->toContain("\$artisan = 'sudo -u www-data php artisan';")
        ->toContain("\$handOver = 'chown -R --from=root:root www-data:www-data .';")
        ->toContain("\$repository = 'https://github.com/aleksandrkopelevitch/inventario-solucoes.git';");

    preg_match('/\$checkout = .*?;\n/s', $script, $checkout);

    expect($checkout[0])
        ->toContain('mktemp -d')
        ->toContain("trap 'rm -rf")
        ->toContain('git clone --quiet --depth 1')
        ->toContain('{$repository}')
        ->toContain('exit 1')
        ->not->toContain('$appDir');
});

it('runs no supervisor program as root and logs only to /var/log', function (string $file) {
    $sections = preg_split('/^(?=\[)/m', preg_replace('/^\s*;.*$/m', '', file_get_contents(base_path("deploy/supervisor/{$file}"))));
    $programs = array_filter($sections, fn (string $section) => str_starts_with($section, '[program:'));

    expect($programs)->not->toBeEmpty();

    foreach ($programs as $program) {
        expect($program)
            ->toMatch('/^user=www-data$/m')
            ->toMatch('/^redirect_stderr=true$/m');

        preg_match_all('/^\w*logfile=(.*)$/m', $program, $logs);

        expect($logs[1])->not->toBeEmpty();

        foreach ($logs[1] as $log) {
            expect($log)->toMatch('#^/var/log/[\w.-]+\.log$#');
        }
    }
})->with(array_map('basename', glob(__DIR__ . '/../../deploy/supervisor/*.conf')));
