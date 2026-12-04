<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key'    => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Microsoft Entra ID (SSO for the knowledge base)
    |--------------------------------------------------------------------------
    |
    | OIDC / authorization-code flow, through laravel/socialite and the
    | `azure` driver (SocialiteProviders\Azure). The key is named `azure`
    | because that is the name the driver reads; everything the APP calls it is
    | "Entra", which is what the product is called now.
    |
    | `tenant` is a real tenant id and NEVER `common` or `organizations`. That
    | is the difference between "somebody from Leo" and "somebody with any
    | Microsoft account anywhere", and it is enforced twice on purpose: the
    | authorize/token endpoints are tenant-scoped (so another tenant's user
    | cannot even get a code), and `ResolveEntraUser` checks the mailbox domain
    | again on the way back. The second check is what catches a GUEST account —
    | an external person invited INTO the Leo tenant is a legitimate user of
    | this tenant and is not a Leo employee.
    |
    | CLIENT SECRET: an encrypted environment variable in production
    | (`php artisan env:encrypt`), like every other credential in this app. It
    | is a bearer credential for the app's own identity at Entra, and Entra
    | secrets are valid for up to 24 months.
    |
    | Turning `enabled` off leaves the password form as the only door, which is
    | exactly the state this ships in until the app registration exists.
    */
    'azure' => [
        'enabled'       => (bool) env('ENTRA_SSO_ENABLED', false),
        'client_id'     => env('ENTRA_CLIENT_ID'),
        'client_secret' => env('ENTRA_CLIENT_SECRET'),
        'tenant'        => env('ENTRA_TENANT_ID'),
        'redirect'      => env('ENTRA_REDIRECT_URI'),

        /*
        | The mailbox domains an SSO sign-in may carry. A tenant holds guests
        | and service identities as well as employees, so "authenticated by our
        | tenant" is not the same claim as "works at Leo Madeiras" — this is
        | what makes it one. Comma-separated; matching is exact on the part
        | after the `@`, folded to lowercase, and a subdomain does NOT match
        | (`x@mail.leomadeiras.com.br` is not `@leomadeiras.com.br`).
        */
        'allowed_domains' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('ENTRA_ALLOWED_DOMAINS', 'leomadeiras.com.br')),
        ))),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel'              => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Digibee knowledge base — two corpora, deliberately separate
    |--------------------------------------------------------------------------
    |
    | An agent writing a flowSpec through the MCP (get_digibee_connector_reference)
    | needs more about a connector than its NAME, which is all the component
    | catalog (database/data/digibee_component_catalog.json) holds. Two sources
    | fill that in, and they are not interchangeable:
    |
    | - The PLATFORM DOCS say what a connector can do — parameters, types,
    |   defaults, which ones appear only under a condition. Public HTTP, no
    |   credential, so the sync is safe to schedule inside the app.
    | - Our own PIPELINES say how we spell it — the real JSON keys (the docs
    |   name UI labels: "Stop On Client Error", not `stopOnClientError`), our
    |   `global.*` names and account labels. That one comes out of `digibeectl`,
    |   whose credential can create and delete deployments in production, so it
    |   NEVER runs on the server. See App\Support\Digibee\DigibeectlClient.
    |
    */
    'digibee' => [
        // The published documentation, mirrored by `php artisan digibee:docs:sync`.
        'docs_url'         => env('DIGIBEE_DOCS_URL', 'https://docs.digibee.com'),
        'docs_index'       => env('DIGIBEE_DOCS_INDEX', '/llms.txt'),
        'docs_timeout'     => env('DIGIBEE_DOCS_TIMEOUT', 30),
        'docs_retries'     => env('DIGIBEE_DOCS_RETRIES', 3),
        'docs_retry_sleep' => env('DIGIBEE_DOCS_RETRY_SLEEP', 500),

        // Pages fetched per pool. 581 pages at 8.5 KB average is a ~5 MB
        // corpus; batching keeps the whole sync to a couple of minutes without
        // opening 581 sockets at once against somebody else's docs site.
        'docs_batch' => env('DIGIBEE_DOCS_BATCH', 12),

        // The caderno `digibee:docs:import` writes into: a re-import has to land
        // in the caderno the last one made.
        // Found by SLUG first: people rename it (it became "Digibee • Documentação
        // e Contexto FlowSpec" on 2026-12-03), and a by-name lookup would have
        // made the next weekly import build a second 581-page copy. The name
        // is what a first import creates it with, and the fallback lookup.
        'docs_notebook'      => env('DIGIBEE_DOCS_NOTEBOOK', 'Digibee — Documentação da plataforma'),
        'docs_notebook_slug' => env('DIGIBEE_DOCS_NOTEBOOK_SLUG', 'digibee-documentacao-da-plataforma'),

        // Where the house context for writing a flowSpec lives — the sections
        // "Diretivas" and "Exemplos" (App\Support\Digibee\FlowspecContextNotebook):
        // a caderno and a page in it, both by SLUG, which renames keep (a rename
        // of its first caderno hid it from a by-name lookup). Since 2026-12-03 it
        // is the "flow-spec" page of the platform docs caderno; an empty `page`
        // means the sections are root pages of the caderno.
        'flowspec_context' => [
            'notebook' => env('DIGIBEE_FLOWSPEC_CONTEXT_NOTEBOOK', env('DIGIBEE_DOCS_NOTEBOOK_SLUG', 'digibee-documentacao-da-plataforma')),
            'page'     => env('DIGIBEE_FLOWSPEC_CONTEXT_PAGE', 'flow-spec'),
        ],

        // digibeectl (Windows binary on a developer's machine, authenticated
        // against the real tenant) and where its export lands. The export is
        // under storage/app/private, which is gitignored in full: real
        // pipelines carry internal hostnames and IPs, and only the DERIVED,
        // scrubbed vocabulary is committed.
        'ctl_bin'       => env('DIGIBEECTL_BIN', '/mnt/c/Users/alexandre.kopelevitc/digibeectl/digibeectl.exe'),
        'ctl_timeout'   => env('DIGIBEECTL_TIMEOUT', 120),
        'pipelines_dir' => env('DIGIBEE_PIPELINES_DIR', 'digibee-pipelines'),

        // The two DERIVED artifacts, committed beside the component catalog so
        // a generated flowSpec stays reproducible from a checkout and a change
        // to either shows up in a diff somebody reads. Configurable because a
        // test that rebuilds them must not overwrite the ones in the repo.
        'cards_path'      => env('DIGIBEE_CARDS_PATH', database_path('data/digibee_connector_cards.json')),
        'vocabulary_path' => env('DIGIBEE_VOCABULARY_PATH', database_path('data/digibee_tenant_vocabulary.json')),

        // How many real usages of one connector's params the vocabulary keeps.
        // Enough to show the shape and the optional keys; not so many that the
        // artifact becomes a copy of the export.
        'usage_samples' => env('DIGIBEE_USAGE_SAMPLES', 3),

        // Default cap of ConnectorReference::cardsFor(). A card is ~1-3 KB; the
        // cap is about attention, not size.
        'max_connector_cards' => env('DIGIBEE_MAX_CONNECTOR_CARDS', 6),

        /*
        |----------------------------------------------------------------------
        | Monitor — reading production execution logs (workstation; the
        | server's own session is sent from an admin's browser, "Sessão
        | Digibee", and lives encrypted in `digibee_monitor_sessions`)
        |----------------------------------------------------------------------
        |
        | `digibee:logs` reads what the Monitor screen shows. No digibeectl
        | TOKEN can be granted LOG:READ or MESSAGE:READ (the token screen does
        | not offer them, checked 2026-11-04), and the routes answer 403
        | INSUFFICIENT_PERMISSIONS to every token without them — so the only
        | credential that reads logs is a person's interactive session, the
        | one the browser holds after an IdP login.
        |
        | That session carries the person's WHOLE role (production deletes
        | included), which is why nothing here is read from the environment: the session is captured
        | by `digibee:monitor:login` from a browser window a human signed into,
        | lives in a 0600 file for the ~24h the platform grants it, and the
        | commands refuse to run in production.
        |
        */
        'monitor' => [
            'endpoint' => 'https://core.godigibee.io',
            'app_url'  => 'https://www.godigibee.io',

            // The realm's IdP entry point (SAML through Digibee's auth host).
            // The app's /login page is the Digibee-password form, which this
            // realm does not use, so a session is started HERE instead.
            'login_url' => env(
                'DIGIBEE_MONITOR_LOGIN_URL',
                'https://leomadeiras.auth.godigibee.io/oauth2/authorize?client_id=220cee33-65b1-4c73-ad5a-a13bd8ff41ae'
                    . '&response_type=code&redirect_uri=%2Fsamlv2%2Fcallback%2F220cee33-65b1-4c73-ad5a-a13bd8ff41ae',
            ),
            'realm'   => env('DIGIBEE_REALM', 'leomadeiras'),
            'timeout' => 60,

            'session_path' => storage_path('app/private/digibee-monitor/session.json'),
            'profile_path' => storage_path('app/private/digibee-monitor/browser-profile'),

            // Who is told the SERVER's session lapsed (DigibeeSessionExpiredMail,
            // App\Support\Digibee\Monitor\ServerSession::alarm()). A
            // comma-separated list of addresses; empty means every admin. Set
            // in production since 2026-11-30 to the one person who renews the
            // session: the alarm went to all six admins, and only one of them
            // can act on it.
            'session_alert_to' => array_values(array_filter(array_map(
                'trim',
                explode(',', (string) env('DIGIBEE_SESSION_ALERT_TO', '')),
            ))),

            // Local browser plumbing. Playwright is not a project dependency
            // (it lives in the npx cache here) and WSL lacks libasound, so both
            // are paths on THIS machine rather than anything committed.
            'playwright_path'    => env('DIGIBEE_MONITOR_PLAYWRIGHT', ''),
            'ld_library_path'    => env('DIGIBEE_MONITOR_LD_LIBRARY_PATH', ''),
            'login_wait_seconds' => 300,
        ],

        /*
        |----------------------------------------------------------------------
        | Data Streaming capture — a proof of concept, not a feature
        |----------------------------------------------------------------------
        |
        | No digibeectl token can read logs, and Digibee's Data Streaming PUSHES
        | logs and completed executions to Datadog, Splunk or New Relic. Its
        | Splunk option takes a full Endpoint URL plus a token we choose, so it
        | can point at `POST /services/collector` here. What it actually sends
        | (record shape, gzip, batch size, test and prod mixed, volume) is
        | documented nowhere; this captures it, redacted, to files, so the real
        | ingestion can be specified from measurements.
        |
        | Off unless the token is set — the routes answer 404 without it. The
        | token is a credential for a public endpoint, so in production it is an
        | ENCRYPTED environment variable. Remove it to switch the capture off.
        | `max_bytes` bounds what the capture writes in total (counted in the
        | cache): past it, batches are acknowledged and dropped.
        |
        */
        'stream_capture' => [
            'token'     => (string) env('DIGIBEE_STREAM_CAPTURE_TOKEN', ''),
            'dir'       => 'digibee-stream-capture',
            'max_bytes' => (int) env('DIGIBEE_STREAM_CAPTURE_MAX_BYTES', 200 * 1024 * 1024),
        ],
    ],

    /*
    | Documentation "AI assist" — populates the current page via LLM based on
    | a prompt + Solution context documents (App\Services\Documentation).
    | Env-driven like `cati`; the API key is read by config/ai.php
    | from the laravel/ai package (provider gemini => GEMINI_API_KEY).
    */
    /*
    |--------------------------------------------------------------------------
    | CATI submissions — the adaptive interview
    |--------------------------------------------------------------------------
    |
    | Same env-driven pattern as `documentation_ai`; the API key
    | is read by config/ai.php from the laravel/ai package (provider gemini =>
    | GEMINI_API_KEY).
    |
    */
    'cati' => [
        'provider' => env('CATI_AI_PROVIDER', 'gemini'),
        'model'    => env('CATI_AI_MODEL', 'gemini-3.6-flash'),
        'timeout'  => env('CATI_AI_TIMEOUT', 180),

        // 2-3 past submissions: more dilutes the signal instead of adding to
        // it — the same conclusion the flowSpec corpus reached.
        'max_examples' => env('CATI_MAX_EXAMPLES', 3),

        // Correction loop for the slide-condensation pass: a section that comes
        // back too long is asked again, naming what was wrong. Only that pass
        // uses it — the interview has nothing to validate against.
        'max_attempts' => env('CATI_MAX_ATTEMPTS', 3),

        // Ceiling on the gathered material folded into one turn. A single old
        // deck is ~10k chars, so this holds several without crowding out the
        // checklist and the conversation history.
        'doc_budget_chars' => env('CATI_DOC_BUDGET_CHARS', 60000),

        // Ceiling on the conversation history folded into one turn.
        //
        // Everything else in this prompt is already bounded — material by
        // `doc_budget_chars`, examples by `max_examples`, guidelines by
        // curation — and the history was the one part that grew forever while
        // being re-sent on EVERY turn. A long interview is the normal case
        // here, not the edge one, so the failure mode was a provider error
        // arriving halfway through a submission somebody had been filling in
        // all afternoon.
        //
        // Trimmed oldest-first and always reported to the model
        // (SubmissionChatPromptBuilder::historySection) — a conversation that
        // silently forgot its own beginning reads as the assistant losing
        // track.
        'history_budget_chars' => env('CATI_HISTORY_BUDGET_CHARS', 40000),

        // Aggregate byte ceiling for native attachments (PDF/image) in one
        // request, mirroring documentation_ai.
        'max_attachment_bytes' => env('CATI_MAX_ATTACHMENT_BYTES', 20971520),

        // Past this many characters, a paste into the interview's composer
        // becomes a `text` material source instead of the message itself —
        // the Claude client's behaviour. Mirrored in cati-chat.js (served
        // from here, so the two can't drift), and deliberately the same
        // default as the flowSpec composer: it is the same gesture.
        'paste_threshold_chars' => env('CATI_PASTE_THRESHOLD_CHARS', 2000),

        // Ceiling for ONE pasted text source. Well above the prose `message`
        // cap of 8000 because the whole point is that a pasted document is
        // not prose — a previous CATI deck reads out at ~10k characters, and
        // `doc_budget_chars` is what actually decides how much of it reaches
        // a prompt.
        'max_pasted_chars' => env('CATI_MAX_PASTED_CHARS', 200000),

        // Deck rendering (Fase 2). The renderer is a Python script driven over
        // Symfony Process — python-pptx opens the real corporate template and
        // uses its layouts, which is what keeps a generated deck from looking
        // "almost" corporate. See docs/cati-fase-2.md for the venv setup.
        'python'        => env('CATI_PYTHON', base_path('.venv-cati/bin/python')),
        'deck_script'   => env('CATI_DECK_SCRIPT', base_path('scripts/render_deck.py')),
        'deck_template' => env('CATI_DECK_TEMPLATE', resource_path('cati/cati-template.pptx')),
        'deck_timeout'  => env('CATI_DECK_TIMEOUT', 120),
    ],

    'documentation_ai' => [
        'provider' => env('DOCS_AI_PROVIDER', 'gemini'),
        'model'    => env('DOCS_AI_MODEL', 'gemini-3.6-flash'),
        'timeout'  => env('DOCS_AI_TIMEOUT', 180),
        // "Gerar com IA" on a "Diagrama UML" block (UmlDraftService) answers
        // INSIDE a request, with somebody watching a button spinner, so 180s
        // is not a timeout there — it is a hung tab. Per call: the repair
        // round is skipped once the first call has used half of it, so the
        // request stays near 1.5×.
        'uml_timeout' => env('DOCS_AI_UML_TIMEOUT', 60),
        // The catalog (slug — name) the model may bind elements to. All or
        // none: past this, a truncated list would read as complete and the
        // model would invent a slug for a solution past the cut.
        'uml_max_catalog' => env('DOCS_AI_UML_MAX_CATALOG', 400),
        // Character budget for TEXT context documents embedded in the prompt
        // (PDF/image go as attachments, outside this limit).
        'doc_budget_chars'      => env('DOCS_AI_DOC_BUDGET_CHARS', 60000),
        'max_context_documents' => env('DOCS_AI_MAX_CONTEXT_DOCUMENTS', 10),
        // Other documentation PAGES a turn may be given as reference, and the
        // characters they get between them. Separate from `doc_budget_chars`
        // on purpose: an uploaded document and a page of this app compete for
        // the same prompt, and one runaway 100k page must not be able to push
        // out the PDF somebody attached (or the other way round).
        //
        // Five, and 40k between them: a documentation page in the imported
        // corpus averages ~10k characters, so this is "a handful of pages"
        // rather than "a caderno" — which is the right unit, since the point is
        // the two or three systems on the other end of what is being
        // documented. Past the budget the remaining pages are omitted and
        // FLAGGED (meta.omitted_pages), never dropped in silence: somebody
        // picked them by hand.
        'max_context_pages' => env('DOCS_AI_MAX_CONTEXT_PAGES', 5),
        'page_budget_chars' => env('DOCS_AI_PAGE_BUDGET_CHARS', 40000),
        // Pasting more than this many characters into the Assiste IA composer
        // turns the paste into a context document instead of stuffing the
        // textarea — the same gesture the F8 composer has, and the same number.
        // Mirrored client-side (docs-chat.js reads it off the composer's config
        // attribute, so the two cannot drift).
        'paste_threshold_chars' => env('DOCS_AI_PASTE_THRESHOLD_CHARS', 2000),
        // Ceiling for ONE pasted context document. Sized for a whole pipeline
        // JSON, which is minified on the way in (AttachContextText); what
        // actually reaches the prompt is bounded again by doc_budget_chars.
        'max_pasted_chars' => env('DOCS_AI_MAX_PASTED_CHARS', 200000),
        // Aggregate byte ceiling for native attachments (PDF/image) in one
        // generation — below the Gemini API's ~20MB inline-request limit; once
        // exceeded, further attachments are omitted (flagged in meta.omitted_attachments).
        'max_attachment_bytes' => env('DOCS_AI_MAX_ATTACHMENT_BYTES', 18000000),
        // A generation stuck in `pending` past this many seconds is treated as
        // orphaned: its worker died mid-job (e.g. `composer dev` restarted)
        // without running handle() (=> completed) or failed() (=> failed), so
        // it never leaves `pending` on its own and blocks every future draft
        // for the same target. Matches the queue's retry_after (900s) — the
        // point past which Laravel itself assumes a reserved job is dead — and
        // stays well above the job's own $timeout (600s), so a slow-but-alive
        // generation is never reaped by mistake.
        'stale_after' => (int) env('DOCS_AI_STALE_AFTER', 900),
    ],

    /*
    |--------------------------------------------------------------------------
    | GitBook import — pulling existing spaces into the documentation hub
    |--------------------------------------------------------------------------
    |
    | One-way pull (`php artisan gitbook:import`): a GitBook space becomes a
    | standalone DocumentationGroup and each of its pages a DocumentationPage.
    | Strictly read-only against GitBook — nothing here ever writes back.
    |
    | `token` is a personal API token (GitBook › Developer settings), which
    | only needs the `space:read` scope. It is a credential: in production it
    | belongs in Laravel's encrypted environment file, not in a plain .env.
    |
    */
    'gitbook' => [
        'token' => env('GITBOOK_API_TOKEN'),
        'url'   => env('GITBOOK_API_URL', 'https://api.gitbook.com/v1'),

        // The markdown endpoint is one request PER PAGE, so a 200-page space
        // is 200 round trips — worth a generous timeout, but a real one.
        'timeout' => (int) env('GITBOOK_API_TIMEOUT', 30),

        // Embedded images/files are re-hosted into the page's own `docs`
        // collection so the imported Markdown never points back at GitBook's
        // CDN (a link that dies the day the space does). Ceiling per asset.
        // 64MB. Sized from the corpus rather than guessed: the first full
        // import left 12 assets behind for size alone, the largest 59.5MB.
        // Note this is only ever HALF the answer — `GitbookAssetImporter`
        // takes the smaller of this and `media-library.max_file_size`, and it
        // was Spatie's 10MB default doing the clamping, not this number.
        'max_asset_bytes' => (int) env('GITBOOK_MAX_ASSET_BYTES', 67108864),

        // An import is one request per page, so a space is a long chain of
        // them and a single transient blip would otherwise end the whole run.
        // Observed for real on the first live import: WSL2 here reports
        // `System clock synchronized: no` and its DNS resolution intermittently
        // times out, so `cURL error 28: Resolving timed out` landed mid-scan.
        // Retries cover connection errors and 429/5xx only — a 404 is an
        // answer, not a blip. `retry_sleep` is milliseconds; tests set it to 0.
        'retries'     => (int) env('GITBOOK_API_RETRIES', 3),
        'retry_sleep' => (int) env('GITBOOK_API_RETRY_SLEEP', 500),
    ],

];
