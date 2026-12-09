@servers(['web' => 'akop'])

{{--
    THE deploy path for this project (`envoy run deploy`). The live app is a
    DigitalOcean VM, reached through the `akop` alias in ~/.ssh/config.

    A parallel `deploy.sh` used to sit beside this file and was deleted on
    2026-08-28 as an older version of the same thing — it deployed to
    /var/www/isol rather than the real /var/www/isol/public_html, so the two
    disagreed about where the app even lives. `storage:link --force` came over
    from it (with its reasoning, below).

    That file also named the supervisor program `laravel-worker` while this one
    restarts the `isol:` group. `supervisorctl status` on the droplet settled it
    on 2026-08-28: NEITHER existed — the box ran akop-pro's two programs,
    laravel-horizon and laravel-newsletter, and nothing whatsoever for isol, so
    this app had no queue worker in production. deploy/supervisor/isol-queue.conf
    now exists and defines group `isol` + program `isol-queue`, which is what
    makes the 'supervisor' task below correct as written. Run it once
    (`envoy run supervisor`) to publish that program; it is not part of the
    deploy story, so a normal deploy leaves it alone.

    Note inherited from akop.pro's version of this file: no dedicated migration
    DB connection exists in config/database.php here (unlike akop.pro's
    'pgsql_migrations'), so `migrate` runs against the default connection.

    ROOT STAYS OUT OF THE APP'S FOLDER (README § Deploy). The SSH session is
    root, and www-data — php-fpm, the queue workers, the scheduler — can write
    the whole folder. So anything root runs, installs or writes there would turn
    a break-in to the app into root on the machine at the next deploy: a git
    hook, a Composer plugin, an npm install script, a link where root writes, a
    supervisor program. Every command a task runs inside the folder therefore
    goes through $asApp, $artisan or $handOver, and a task that installs
    something as root fetches it itself ($checkout). DeployScriptTest holds it.
--}}

@setup
    $branch = $branch ?? 'main';
    $appDir = '/var/www/isol/public_html';

    // Composer and npm run code that came from the registries — plugins,
    // install scripts, the whole Vite build — and git runs what the repository
    // tells it to (hooks, `core.fsmonitor`, filters), with `.git` writable by
    // www-data. So all of them run as www-data, read-only commands (`git diff`,
    // `git rev-parse`, `cat`, `ls`) included. `-H` gives them www-data's home
    // for their caches. A redirect (`>`) is opened by the shell that reads the
    // line, which is root's, so a write goes inside `sh -c '...'` run as www-data.
    $asApp = 'sudo -H -u www-data';

    // Everything artisan writes — the config/route/event/view/icon caches, the
    // maintenance file, the day's log — belongs to the user that later rewrites
    // it, and that is never root.
    $artisan = 'sudo -u www-data php artisan';

    // Git replaces any file of the tree, so all of it has to be www-data's:
    // whatever a root command left behind is handed over first. From inside the
    // folder, on `.`, never on a path below it: that path could be a link
    // www-data planted, and `-R` follows none it meets. `--from` is what leaves
    // `.env` alone, which is root's with www-data's group. chown, never
    // `chmod -R`: the `0700` of a private media directory is deliberate.
    $handOver = 'chown -R --from=root:root www-data:www-data .';

    // Public, so the server needs no credential to fetch it.
    $repository = 'https://github.com/aleksandrkopelevitch/inventario-solucoes.git';

    // What root itself installs (the supervisor configuration) is fetched into
    // a folder only root can write, never taken from $appDir: a program planted
    // in a supervisor file runs as root. It leaves the path in `$src`, and the
    // folder goes when the task ends.
    $checkout = "src=\$(mktemp -d) && trap 'rm -rf \"\$src\"' EXIT"
        ." && git clone --quiet --depth 1 --branch {$branch} {$repository} \"\$src/repo\""
        .' || { echo "==> ERROR: could not fetch the repository"; exit 1; }';
@endsetup

@story('deploy')
    pull
    composer
    npm
    artisan
@endstory

@task('pull', ['on' => 'web'])
    echo "==> Accessing {{ $appDir }}"
    cd {{ $appDir }}

    echo "==> Handing the tree to www-data"
    {{ $handOver }}

    echo "==> Putting application into maintenance mode"
    {{ $artisan }} down --refresh=15 --retry=10

    echo "==> Pulling {{ $branch }}"
    {{-- Over HTTPS: the repository is public, and the fetch runs as www-data,
         which holds no key for it. --}}
    {{ $asApp }} git remote set-url origin {{ $repository }}
    {{ $asApp }} git fetch origin {{ $branch }}
    {{-- The commit being replaced, for the 'npm' task to diff against. --}}
    {{ $asApp }} sh -c 'git rev-parse HEAD > storage/framework/deploy-previous-head'
    {{ $asApp }} git reset --hard origin/{{ $branch }}
@endtask

@task('composer', ['on' => 'web'])
    cd {{ $appDir }}

    echo "==> Installing PHP dependencies"
    {{ $asApp }} composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev
@endtask

@task('npm', ['on' => 'web'])
    cd {{ $appDir }}

    {{--
        Only when something the build reads changed since the commit this
        deploy replaced. `npm ci` + `vite build` is the heaviest step of a
        deploy — hundreds of MB of RAM and a CPU burst on a droplet shared with
        two other apps, inside the maintenance window — and most deploys ship
        PHP alone, rebuilding byte-identical assets.

        The list is every input of the build: resources/ (CSS, JS, fonts,
        images, and the Blade views Tailwind scans), the npm and Vite configs,
        composer.lock (Tailwind scans the framework's pagination views), and
        the PHP files app.css names in an `@source` — a new path there must be
        added here too, or a class only it uses ships on the next build that
        happens for some other reason. No previous head, no manifest, or any
        doubt (`git diff` failing on an unknown commit) means build. `|| true`
        so a missing head file reads as empty instead of failing the line.
    --}}
    PREVIOUS=$({{ $asApp }} cat storage/framework/deploy-previous-head 2>/dev/null || true)
    if [ -n "$PREVIOUS" ] && {{ $asApp }} test -f public/build/manifest.json && {{ $asApp }} git diff --quiet "$PREVIOUS" HEAD -- \
        resources package.json package-lock.json vite.config.js composer.lock \
        app/Support/CategoryPalette.php app/Support/GitbookRenderer.php app/Enums; then
        echo "==> Assets unchanged since $PREVIOUS — skipping npm ci and the build"
    else
        echo "==> Installing Node dependencies"
        {{ $asApp }} npm ci --prefer-offline

        echo "==> Compiling assets for production"
        {{ $asApp }} npm run build
    fi
@endtask

@task('artisan', ['on' => 'web'])
    cd {{ $appDir }}

    echo "==> Running migrations"
    {{ $artisan }} migrate --force

    {{--
        Passport's signing keys are NOT in the repository (storage/*.key is
        gitignored) and cannot be, so a deploy can only check that the one-off
        `envoy run passport` has been run. A missing key is not a broken deploy —
        the whole app works without it except the MCP OAuth handshake — so this
        warns rather than aborts. Nothing regenerates them here: a new key pair
        invalidates every access token already issued, which would sign every
        connected person out on a deploy that only meant to ship a view.
    --}}
    if ! {{ $asApp }} test -f storage/oauth-private.key; then
        echo "==> WARNING: Passport keys missing — run 'envoy run passport'. MCP OAuth is down until then."
    fi

    {{--
        --force recreates the symlink instead of printing a misleading
        "ERROR ... already exists" on every deploy. It only removes the path
        when it is already a symlink, so a real public/storage directory is
        never touched. Solution and company logos are plain files on the public
        disk (logo_path, not MediaLibrary), so without this link they 404.
    --}}
    echo "==> Linking public storage"
    {{ $artisan }} storage:link --force

    echo "==> Clearing and rebuilding caches"
    {{ $artisan }} config:cache
    {{ $artisan }} route:cache
    {{ $artisan }} view:cache
    {{ $artisan }} event:cache
    {{ $artisan }} icons:cache

    echo "==> Restarting queue workers"
    {{ $artisan }} queue:restart

    echo "==> Bringing application back online"
    {{ $artisan }} up

    {{--
        Every deploy, and harmless when there is nothing to do: it queues the
        lighter web rendition of each documentation image that has none yet
        (the whole existing corpus on the first run, a failed job on a later
        one) and queues NOTHING once they all have one. It only dispatches —
        the workers write the files. After `up`, because the app does not need
        to wait for it. `|| echo` because a failure here costs lighter images,
        never the deploy.
    --}}
    echo "==> Queueing web renditions for documentation images"
    {{ $artisan }} documentation:web-images || echo "==> WARNING: documentation:web-images failed — images keep serving their originals."

    {{--
        Same idea for the plain uploads on the public disk (logos, photos,
        hosting pictures): a 256px WebP beside each one, made synchronously
        here rather than queued — a few hundred small files, seconds on the
        first run, nothing once they all have one.
    --}}
    echo "==> Making thumbnails for logos and photos"
    {{ $artisan }} images:thumbnails || echo "==> WARNING: images:thumbnails failed — lists keep drawing the originals."

    {{--
        Builds the documentation search indexes, so the first reader to search
        after a deploy is not the one who pays for it ("Indexando N cadernos…"
        on /docs). Seconds when nothing changed; the first run, or one after the
        index format's VERSION is bumped, builds everything (~70 s on the dev
        corpus). After `up` for the same reason as the line above: readers can
        search meanwhile, and whoever gets there first builds what they need.
        `|| echo` because a failure here costs a slow first search, never the
        deploy. Also scheduled daily (routes/console.php), since an index
        expires a week after it was built.
    --}}
    echo "==> Warming the documentation search indexes"
    {{ $artisan }} documentation:search-warm || echo "==> WARNING: documentation:search-warm failed — the first searches will build their own indexes."

    echo "==> Deployment completed!"
@endtask

{{--
    Rolls back both code and schema.

    Unlike akop.pro (whose migrations mostly have no down()), this project's
    migrations are almost entirely reversible: 74 of 75 files under
    database/migrations/ implement down(). The one exception is
    2026_03_25_022643_create_media_table.php (Spatie's stock media-table
    migration ships with no down() method at all) — if that migration is in
    the batch being rolled back, its table is silently left in place while
    its row is removed from the migrations table, same failure mode akop.pro
    hits on every migration. Everything else in a rolled-back batch reverts
    cleanly.
--}}
@task('rollback', ['on' => 'web'])
    cd {{ $appDir }}

    echo "==> Handing the tree to www-data"
    {{ $handOver }}

    echo "==> Putting application into maintenance mode"
    {{ $artisan }} down --refresh=15 --retry=10

    echo "==> Rolling back the last migration batch"
    {{ $artisan }} migrate:rollback --force --step=1

    echo "==> Rolling back to previous commit"
    {{ $asApp }} git reset --hard HEAD~1

    echo "==> Recompiling assets"
    {{ $asApp }} composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev
    {{ $asApp }} npm ci --prefer-offline && {{ $asApp }} npm run build

    echo "==> Rebuilding caches"
    {{ $artisan }} optimize
    {{ $artisan }} icons:cache

    echo "==> Restarting queue workers"
    {{ $artisan }} queue:restart

    echo "==> Bringing application back online"
    {{ $artisan }} up
@endtask

@task('cache:clear', ['on' => 'web'])
    cd {{ $appDir }}

    {{ $artisan }} config:clear
    {{ $artisan }} route:clear
    {{ $artisan }} view:clear
    {{ $artisan }} event:clear
    {{ $artisan }} cache:clear
    {{ $artisan }} icons:cache

    echo "==> Caches cleared"
@endtask

@task('down', ['on' => 'web'])
    cd {{ $appDir }}
    {{ $artisan }} down --refresh=15 --retry=10
@endtask

@task('up', ['on' => 'web'])
    cd {{ $appDir }}
    {{ $artisan }} up
@endtask

{{--
    Outside the 'deploy' story: run manually (envoy run supervisor) when the
    .conf changes — and ONCE up front, since this app had no worker on the
    droplet at all until deploy/supervisor/isol-queue.conf was added. That file
    defines [group:isol] + [program:isol-queue], matching the names below.

    Root installs the file, so it reads nothing from the app's folder: it
    clones {{ $branch }} from GitHub into a folder of its own ($checkout), which
    means the configuration follows the branch on GitHub, not what is deployed.
--}}
@task('supervisor', ['on' => 'web'])
    echo "==> Publishing supervisor configuration from {{ $branch }}"
    {{ $checkout }}
    install -m 0644 "$src/repo/deploy/supervisor/isol-queue.conf" /etc/supervisor/conf.d/isol-queue.conf

    echo "==> Reloading supervisor"
    sudo supervisorctl reread
    sudo supervisorctl update

    sudo supervisorctl restart isol:

    echo "==> Supervisor updated"
    sudo supervisorctl status isol:*
@endtask

{{--
    Outside the 'deploy' story, like 'supervisor': run ONCE, by hand, when this
    app first gains its OAuth server or if the keys are ever lost.

    `passport:keys` writes storage/oauth-private.key (0600) and its public half,
    and WHO writes them matters: php-fpm serves as www-data, and a 0600 key
    owned by root is a key the app cannot read. $artisan runs it as www-data,
    like every artisan call in this file.

    This was learned the slow way on 2026-09-16: the keys were never generated
    after the first deploy, league/oauth2-server threw `Invalid key supplied`
    while merely looking at a request, and every anonymous probe answered 500.
    Claude Desktop reads a 500 as "not an MCP server" and stops at "não foi
    possível verificar o servidor". The middleware degrades to a 401 now, so the
    same mistake is legible rather than fatal — but the connector still cannot
    work until this task has run.

    Regenerating invalidates every access token already issued: everybody who
    connected a chat client has to authorize again. That is the intended way to
    cut all connections at once, and a bad accident otherwise.
--}}
@task('passport', ['on' => 'web'])
    cd {{ $appDir }}
    {{ $artisan }} passport:keys
    {{ $asApp }} ls -l storage/oauth-private.key storage/oauth-public.key
@endtask

{{--
    Outside the 'deploy' story: run ONCE, by hand, to create the knowledge
    base's landing (the home caderno behind `/docs`). After that the page is
    edited in Cadernos like any other, and the seeder refuses to touch an
    existing home — so a second run is harmless, and it is still not something
    a deploy should do: a home somebody deliberately deleted would come back.

    As www-data like every artisan call: the seeder uploads the page's pictures
    into storage, and files written as root are files php-fpm cannot serve.
    `--force` because SeedCommand refuses to run in production
    without it, and there is no TTY here to confirm.
--}}
@task('kb-home', ['on' => 'web'])
    cd {{ $appDir }}
    {{ $artisan }} db:seed --force --class=KnowledgeBaseHomeSeeder
@endtask
