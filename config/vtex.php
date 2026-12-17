<?php

/*
|--------------------------------------------------------------------------
| E-Commerce / VTEX dashboard (`/vtex`)
|--------------------------------------------------------------------------
|
| The pipelines between Leo's VTEX store (account `leob2c`) and the SAP,
| through Digibee (App\Enums\DigibeeBoard::Vtex): every pipeline tagged
| `vtex-2026`, plus `api-integra-estoque-preco`, the SAP CPI's batch that
| feeds the stock and price events. Read from production logs on 2026-12-11.
|
| Each pipeline answers in its own shape, none of them with a `success`
| boolean, so the board reads them with its own reader (`vtex`,
| App\Support\SplitFiscal\VtexReading):
|
| - a batch's counters, `{"total", "success", "failed"}` (evt-pedido-vtex-sap)
|   or the same under `resumo` (api-integra-estoque-preco);
| - VTEX's own `{"data": [], "updateCount": 1}` (stock and price);
| - a `code` (api-consulta-cliente-vtext-bq answers 404 for a customer the
|   BigQuery does not know — an answer, not a failure: `ok_codes`);
| - the pipeline's error block, `{"message", "error": {"code", "body"}}`
|   (api-atualiza-pedido-sap-vtex refusing an SAP payload);
| - a webhook's acknowledgement, which only says the message was taken
|   (`accepted_when`, matched against its `message`/`mensagem`).
|
| Volume: stock runs ~1,200 times a MINUTE and price ~1,550 (~3.9 million a
| day together, Digibee's own totals on 2026-12-17), which is why this board
| reads with a short overlap and many pages, keeps their single executions 24
| hours, and counts them in the five-minute rollup for its three days.
|
*/

return [

    'title'              => 'E-Commerce / VTEX',
    'description'        => 'Acompanhe, quase em tempo real, o que a loja virtual (VTEX) troca com o SAP pela Digibee: pedidos, clientes, estoque e preço — o que foi enviado, o que voltou e o que deu erro.',
    'search_placeholder' => 'Pedido, SKU, loja ou erro…',
    'privacy_note'       => 'Credenciais aparecem mascaradas; os cabeçalhos HTTP não são guardados.',

    // `vtex`: each pipeline's own answer shape (VtexReading, above).
    'reader' => 'vtex',

    'environment' => 'prod',

    // Left to right on the board: the SAP on the left, the store on the right.
    'systems' => [
        'sap'     => ['name' => 'SAP', 'phrase' => 'o SAP', 'logo' => 'sap'],
        'digibee' => ['name' => 'Digibee', 'phrase' => 'a Digibee', 'logo' => 'digibee'],
        'vtex'    => ['name' => 'VTEX', 'phrase' => 'a VTEX', 'logo' => 'vtex'],
    ],

    // A system one step reaches that is not on the systems strip: the
    // customer lookup asks Leo's data warehouse, not the SAP. Its lane is drawn
    // between the two systems it connects.
    'extra_systems' => [
        'bigquery' => ['name' => 'BigQuery', 'phrase' => 'o BigQuery', 'logo' => 'bigquery'],
    ],

    // `kind` `sincrona`: the answer is the outcome. Two optional keys per step:
    // `ok_codes` — HTTP codes that are an answer, not a failure — and
    // `accepted_when` — a pattern on the answer's message that means the
    // message was taken (a webhook that hands the work to an event).
    'processes' => [
        'pedidos' => [
            'name'        => 'Pedidos',
            'description' => 'A VTEX avisa cada mudança de um pedido; a Digibee busca o pedido completo e o envia ao SAP, e o SAP devolve à VTEX o andamento (faturado, cancelado).',
            'steps'       => [
                [
                    'pipeline'      => 'webhook-pedido-vtex', 'kind' => 'sincrona',
                    'label'         => 'Aviso de pedido (webhook)', 'from' => 'vtex', 'to' => 'sap',
                    'reference'     => ['Pedido {OrderId} · {State}', 'Pedido {OrderId}'],
                    'accepted_when' => '/evento de processamento/i',
                ],
                [
                    'pipeline'  => 'evt-pedido-vtex-sap', 'kind' => 'sincrona',
                    'label'     => 'Pedido enviado ao SAP', 'from' => 'vtex', 'to' => 'sap',
                    'reference' => ['Pedido {OrderId} · {State}', 'Pedido {OrderId}'],
                ],
                [
                    'pipeline'  => 'api-atualiza-pedido-sap-vtex', 'kind' => 'sincrona',
                    'label'     => 'Andamento do pedido', 'from' => 'sap', 'to' => 'vtex',
                    'reference' => ['Pedido {idPedidoFilho} · {status}', 'Pedido {idPedidoFilho}'],
                ],
            ],
        ],
        'clientes' => [
            'name'        => 'Clientes',
            'description' => 'Um cadastro criado ou alterado na loja vai para o SAP; a loja também consulta no BigQuery se o documento já é cliente da Leo.',
            'steps'       => [
                [
                    'pipeline' => 'webhook-clientes-vtex', 'kind' => 'sincrona',
                    'label'    => 'Cadastro de cliente', 'from' => 'vtex', 'to' => 'sap',
                    // The id, not the name: a name typed into the store may
                    // carry a CPF the redactor cannot tell from other digits.
                    'reference'     => ['Cadastro {id}'],
                    'accepted_when' => '/sucesso/i',
                ],
                [
                    'pipeline'  => 'api-consulta-cliente-vtext-bq', 'kind' => 'sincrona',
                    'label'     => 'Consulta de cliente', 'from' => 'vtex', 'to' => 'bigquery',
                    'reference' => [],
                    // 404 "Cliente não localizado": the lookup worked.
                    'ok_codes' => [404],
                ],
            ],
        ],
        'estoque-preco' => [
            'name'        => 'Estoque e preço',
            'description' => 'O SAP envia lotes de estoque e preço por loja; a Digibee os separa e atualiza, item a item, o estoque por depósito e o preço de cada SKU na VTEX.',
            'steps'       => [
                [
                    'pipeline'  => 'api-integra-estoque-preco', 'kind' => 'sincrona',
                    'label'     => 'Lote do SAP', 'from' => 'sap', 'to' => 'vtex',
                    'reference' => ['Lote · loja {partnerId}'],
                ],
                [
                    'pipeline'  => 'evt-send-estoque-vtex', 'kind' => 'sincrona',
                    'label'     => 'Estoque', 'from' => 'sap', 'to' => 'vtex',
                    'reference' => ['SKU {SKU} · depósito {warehouseId} · {quantity} un.', 'SKU {SKU}'],
                ],
                [
                    'pipeline'  => 'evt-send-preco-vtex', 'kind' => 'sincrona',
                    'label'     => 'Preço', 'from' => 'sap', 'to' => 'vtex',
                    'reference' => ['SKU {SKU} · loja {partnerId} · R$ {price}', 'SKU {SKU}'],
                ],
            ],
        ],
    ],

    // A pipeline's request fields as a table, one execution per row, under the
    // feed's filters, with a CSV export (App\Support\SplitFiscal\BoardTable).
    // Columns are dot paths into the stored request; `decimal` writes the
    // SAP's "5.900" as "5,900". The price event's shape, as `api-integra-
    // estoque-preco` sends it one SKU and store at a time (production,
    // 2026-12-11): {"SKU", "partnerId", "price", "totalCost", "_delta": {"key",
    // "valor": {"price", "totalCost"}}}.
    'tables' => [
        'precos' => [
            'title'       => 'Atualizações de preço',
            'description' => 'Cada preço que a api-integra-estoque-preco enviou à VTEX (evt-send-preco-vtex), um SKU e uma loja por linha, com os filtros de “Últimas execuções”.',
            'pipeline'    => 'evt-send-preco-vtex',
            'columns'     => [
                'SKU'                    => 'SKU',
                'partnerId'              => 'partnerId',
                'price'                  => ['label' => 'price', 'decimal' => true],
                'totalCost'              => ['label' => 'totalCost', 'decimal' => true],
                '_delta.key'             => '_delta.key',
                '_delta.valor.price'     => ['label' => '_delta.valor.price', 'decimal' => true],
                '_delta.valor.totalCost' => ['label' => '_delta.valor.totalCost', 'decimal' => true],
            ],
        ],
    ],

    // The trigger's HTTP headers: SAP passports, tracing ids, client IPs —
    // noise to this reader, and most of a small call.
    'omit_payload_keys' => ['headers'],

    // ~3.9 million executions a day between stock and price. A run reads
    // five minutes plus a two-minute overlap: ~80 pages of stock and ~110 of
    // price at ~0.6 s each. 150 a pipeline is twice that, so a backlog (the
    // server without a session for a while) shrinks by about a run per run
    // instead of being skipped. A first read looks back one hour.
    'first_lookback_hours' => 1,
    'overlap_minutes'      => 2,
    'max_pages'            => 150,

    'refresh_cooldown_seconds' => 10,

    // The counts (cards, chart) and every other pipeline's executions: three
    // days. Stock's and price's single executions: 24 hours — three days of
    // them would be ~12 million rows on a 4 GB server. Pruned hourly.
    'retention_days' => 3,

    'detail_retention_hours' => [
        'evt-send-estoque-vtex' => 24,
        'evt-send-preco-vtex'   => 24,
    ],

    // Under the feed and the price table, when the period is longer than the
    // shortest detail retention above.
    'detail_note' => 'Estoque e preço: as execuções uma a uma ficam guardadas por 24 horas; os números e o gráfico cobrem o período todo.',
];
