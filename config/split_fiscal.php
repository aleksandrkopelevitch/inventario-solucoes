<?php

/*
|--------------------------------------------------------------------------
| Split Fiscal dashboard (`/split-fiscal`)
|--------------------------------------------------------------------------
|
| The five Digibee pipelines of the Split Fiscal integration, grouped into the
| business processes a non-technical reader recognises, and which system SENDS
| and which RECEIVES in each. See docs-and-specs/split-fiscal-dashboard.md.
|
| The directions were not read from production when this was written: they are
| the natural reading of the names (the main pipeline goes SAP → PromobERP, its
| `-retorno` comes back). If one is wrong, swap its `from`/`to` here — nothing
| else in the code assumes a direction.
|
*/

return [

    // Digibee environment the dashboard reads.
    'environment' => 'prod',

    // The systems a step can connect. `logo` names a partial under
    // resources/views/components/split-fiscal/logos/.
    'systems' => [
        'sap'     => ['name' => 'SAP', 'logo' => 'sap'],
        'digibee' => ['name' => 'Digibee', 'logo' => 'digibee'],
        'promob'  => ['name' => 'PromobERP', 'logo' => 'promob'],
    ],

    // Process → its steps, in the order they happen. Each step is ONE pipeline.
    'processes' => [
        'nota-entrada' => [
            'name'        => 'Nota fiscal de entrada',
            'description' => 'A nota de entrada sai do SAP para o PromobERP, que devolve o retorno do lançamento.',
            'steps'       => [
                ['pipeline' => 'promoberp-nota-entrada', 'label' => 'Envio da nota', 'from' => 'sap', 'to' => 'promob'],
                ['pipeline' => 'promoberp-nota-entrada-retorno', 'label' => 'Retorno do lançamento', 'from' => 'promob', 'to' => 'sap'],
            ],
        ],
        'nota-servico-status' => [
            'name'        => 'Status da nota de serviço',
            'description' => 'O status da nota de serviço é informado ao PromobERP, que devolve o retorno.',
            'steps'       => [
                ['pipeline' => 'promoberp-nota-servico-status', 'label' => 'Envio do status', 'from' => 'sap', 'to' => 'promob'],
                ['pipeline' => 'promoberp-nota-servico-status-retorno', 'label' => 'Retorno do status', 'from' => 'promob', 'to' => 'sap'],
            ],
        ],
        'baixa-titulo' => [
            'name'        => 'Baixa de título',
            'description' => 'A baixa (liquidação) de um título financeiro é comunicada ao PromobERP.',
            'steps'       => [
                ['pipeline' => 'promoberp-baixa-titulo', 'label' => 'Baixa do título', 'from' => 'sap', 'to' => 'promob'],
            ],
        ],
    ],

    // Payload keys tried, in order and case-insensitively, for the business
    // reference shown in the feed (note number, title…). The first scalar
    // value found anywhere in the request (then the response) wins.
    'reference_keys' => [
        'numeroNota', 'numeroNotaFiscal', 'numeroNF', 'numNF', 'nNF', 'notaFiscal', 'nota',
        'chaveAcesso', 'chaveNfe', 'chNFe',
        'numeroTitulo', 'titulo', 'nossoNumero',
        'docNum', 'docEntry', 'belnr', 'xblnr', 'invoiceNumber', 'invoice',
        'numeroDocumento', 'numero', 'id',
    ],

    // The first run looks this far back; later runs start where the last
    // successful one ended, minus the overlap.
    'first_lookback_hours' => 72,
    'overlap_minutes'      => 10,

    // Pages of 100 asked per pipeline per run.
    'max_pages' => 20,

    // "Atualizar agora": at most once in this many seconds, for everybody.
    'refresh_cooldown_seconds' => 10,

    // Local copies are kept as long as Digibee keeps production logs.
    'retention_days' => 10,
];
