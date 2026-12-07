<?php

/*
|--------------------------------------------------------------------------
| Proactive watch
|--------------------------------------------------------------------------
|
| What iSol looks for in its own cadernos: open tasks, missing owners and
| things that expire. Spec: docs-and-specs/proactive-watch.md.
|
*/

return [

    /*
    | Cadernos a scan skips unless it is asked for one by name: vendor docs, data
    | catalogs, retired material and drafts (spec Q2). It becomes a switch per
    | caderno, on the screen, when the board exists.
    */
    'skipped_notebooks' => [
        'digibee-documentacao-da-plataforma',
        'dados-bigquery-gcp',
        'google-cloud-platform-gcp',
        'integracoes-leo-360',
        'integracoes-sap-leo-360',
        'rascunho',
    ],

    /*
    | Characters of page text per model call. A longer page is split between
    | sections, never inside one unless the section alone is over the limit.
    */
    'max_chars_per_call' => (int) env('WATCH_MAX_CHARS_PER_CALL', 24000),

    /*
    | Days a reply is reused for the same text and the same prompt, so a dry run
    | that stopped halfway resumes without paying again.
    */
    'reply_cache_days' => (int) env('WATCH_REPLY_CACHE_DAYS', 7),

    /*
    | A section goes to the model when its folded text (lowercase, no accents)
    | matches one of these at the START of a word. The anchor is what keeps
    | "dependente" from being "pendente" and "manual" from being "anual".
    |
    | The cost of this filter is a miss, and a miss is what the feature exists
    | to prevent: widen it freely, narrow it only against the tests.
    */
    'stems' => [
        // open work
        'pendent', 'pendenc', 'em aberto', 'pontos? (em )?abertos?', 'a definir', 'a confirmar',
        'a iniciar', 'a fazer', 'em andamento', 'em analise', 'aguardando', 'proximos passos',
        'plano de acao', 'falta (definir|confirmar|validar|registrar)', 'quem (renova|responde)',
        // expiration
        'expira', 'expire', 'venc', 'validade', 'valid[oa]s? (ate|por)', 'renova', 'rotac', 'rotacionar',
        'certificados? (digita|ssl|tls|a1|a3|coringa|wildcard)', 'vigencia', 'prazo', 'deadline',
        // periodicity
        'a cada', 'diari', 'semanal', 'quinzenal', 'mensal', 'bimestral', 'trimestr', 'semestr', 'anual',
        'periodic', 'tod[oa]s? (os |as |o |a )?(dia|semana|mes|ano|segunda|terca|quarta|quinta|sexta)',
    ],

    /*
    | A date this recent (or any future one) sends its section to the model even
    | without a stem: "homologação concluída até 18/12/2026".
    */
    'recent_date_days' => 180,

    /*
    | An open item is "possibly old" when its deadline passed this many days ago
    | or, for a task with no deadline, when the newest date on its page did. It
    | is listed apart, never dropped: an old task may still be open.
    |
    | 120 and not 90: the first full run (2026-12-07) put the action plan of the
    | CATI of 26/08/2026 among the old ones, with its twelve actions still open.
    */
    'stale_after_days' => 120,

];
