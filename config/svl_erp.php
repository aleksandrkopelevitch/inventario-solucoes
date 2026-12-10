<?php

/*
|--------------------------------------------------------------------------
| SVL ⇄ ERP dashboard (`/svl-erp`)
|--------------------------------------------------------------------------
|
| The sales-order pipelines between the SVL (Sistema de Vendas Leo, through
| its Anchieta.SAP.Api) and the ERP, drawn by the same board as Split Fiscal
| (App\Enums\DigibeeBoard::SvlErp). See the caderno "SVL Retrofit"
| (svl-retrofit: "Finalizar pedido", "Catálogo de pipelines", "Arquitetura e
| roteamento") and production logs read on 2026-12-10.
|
| Every pipeline here is a synchronous RFC call: the SAP.Api POSTs a SOAP
| envelope, the pipeline converts it and routes it by PARTNER_ID — the store —
| to the SAP CPI → S/4HANA or to Viasoft Construshow, and answers the RFC's
| envelope back. The answer IS the result (`E_RESULTADO` OK/NOK, `E_ERROR`), so
| there is no return pipeline and no "accepted, confirmed later" as in Split
| Fiscal. The answer does not say which ERP gave it (the Viasoft one is
| converted to the same envelope), so the board works it out from the store
| (`destinations`): the right-hand system is "ERP", and each execution names
| the one that served it.
|
*/

return [

    'title'              => 'SVL ⇄ ERP',
    'description'        => 'Acompanhe, quase em tempo real, as ordens de venda que o SVL cria, altera e cancela no ERP pela Digibee: o que foi enviado, o que o ERP respondeu e o que deu erro.',
    'search_placeholder' => 'Pedido, ordem, loja ou erro…',
    'privacy_note'       => 'Credenciais, CPF/CNPJ, e-mails e telefones aparecem mascarados; o endereço de entrega e os cabeçalhos HTTP não são guardados.',

    // `sap-rfc`: a SOAP envelope in, the RFC's envelope out
    // (App\Support\SplitFiscal\SapRfcReading).
    'reader' => 'sap-rfc',

    'environment' => 'prod',

    'systems' => [
        'svl'     => ['name' => 'SVL', 'phrase' => 'o SVL', 'logo' => 'svl'],
        'digibee' => ['name' => 'Digibee', 'phrase' => 'a Digibee', 'logo' => 'digibee'],
        'erp'     => ['name' => 'ERP', 'phrase' => 'o ERP', 'logo' => 'erp'],
    ],

    // Which ERP serves an execution, from the request's `field`: the first
    // rule whose `below` the number is under, or the one without `below`.
    // Stores up to 1999 are Leo's, on the SAP; from 2000 on they are partner
    // stores on Viasoft Construshow (the user's rule, 2026-12-10). Stored per
    // execution (`destination`), counted on the cards, filtered on the feed.
    'destinations' => [
        'field' => 'PARTNER_ID',
        'rules' => [
            ['below' => 2000, 'system' => 'sap'],
            ['system' => 'viasoft'],
        ],
        'systems' => [
            'sap'     => ['name' => 'SAP', 'phrase' => 'o SAP', 'logo' => 'sap', 'detail' => 'lojas Leo (até 1999)'],
            'viasoft' => ['name' => 'Viasoft', 'phrase' => 'a Viasoft', 'logo' => 'viasoft', 'detail' => 'lojas parceiras (2000+)'],
        ],
    ],

    // `kind` `sincrona`: one call, its answer is the outcome.
    //
    // `reference` templates read the RFC's fields, request first, then the
    // response: PURCH_NO_C is the SVL's own order number, E_VBELN / I_VBELN the
    // ERP's sales order, PARTNER_ID the store (which also says which ERP —
    // `destinations` above).
    'processes' => [
        'cria-ordem' => [
            'name'        => 'Criação da ordem de venda',
            'description' => 'Ao finalizar o pedido, o SVL manda a ordem completa (cabeçalho, itens, pagamento) e o ERP devolve o número da ordem ou o motivo da recusa, como material sem estoque.',
            'steps'       => [
                [
                    'pipeline'  => 'zfl-cria-ordem-vendas', 'kind' => 'sincrona',
                    'label'     => 'Finalizar pedido', 'from' => 'svl', 'to' => 'erp',
                    'reference' => ['Pedido {PURCH_NO_C} · ordem {E_VBELN} · loja {PARTNER_ID}', 'Pedido {PURCH_NO_C} · loja {PARTNER_ID}', 'Pedido {PURCH_NO_C}'],
                ],
                [
                    // Not in the caderno yet: seen in production (~60 a day,
                    // v1.7), the same envelope with the order number already
                    // filled in (I_VBELN), to the CPI's zcav_cria_ordem_vendas_v2.
                    'pipeline'  => 'zcav-cria-ordem-vendas', 'kind' => 'sincrona',
                    'label'     => 'Criação ZCAV (ordem já numerada)', 'from' => 'svl', 'to' => 'erp',
                    'reference' => ['Pedido {PURCH_NO_C} · ordem {E_VBELN} · loja {PARTNER_ID}', 'Pedido {PURCH_NO_C} · ordem {I_VBELN}', 'Pedido {PURCH_NO_C}'],
                ],
            ],
        ],
        'status-ordem' => [
            'name'        => 'Status da ordem',
            'description' => 'Depois de criada, o SVL altera o status da ordem no ERP (liberação, atualização); é a chamada mais frequente do processo.',
            'steps'       => [
                [
                    'pipeline'  => 'zfl-muda-status-ordem', 'kind' => 'sincrona',
                    'label'     => 'Mudança de status', 'from' => 'svl', 'to' => 'erp',
                    'reference' => ['Ordem {I_VBELN} · status {I_STATUS} · loja {PARTNER_ID}', 'Ordem {I_VBELN}'],
                ],
            ],
        ],
        'cancela-ordem' => [
            'name'        => 'Cancelamento da ordem',
            'description' => 'O SVL pede o cancelamento da ordem, com o motivo de recusa; o ERP confirma ou devolve o erro.',
            'steps'       => [
                [
                    'pipeline'  => 'zfl-cancela-ordem-vendas', 'kind' => 'sincrona',
                    'label'     => 'Cancelar ordem', 'from' => 'svl', 'to' => 'erp',
                    'reference' => ['Ordem {I_VBELN} · motivo {I_ABGRU} · loja {PARTNER_ID}', 'Ordem {I_VBELN}'],
                ],
            ],
        ],
    ],

    // Payload keys never stored. `headers`: the trigger's HTTP headers (client
    // IPs, tracing ids) — noise to this reader, and the bulk of a small call.
    'omit_payload_keys' => ['headers'],

    // SOAP elements whose CONTENT is never stored: I_ZFLTB010 is the delivery
    // address (street, number, district, CEP) of a customer who may be a
    // person, as plain text the redactor cannot recognise.
    'omit_xml_elements' => ['I_ZFLTB010'],

    // Response elements dropped whole: the RFC echoes the order's tables back,
    // which the request already holds — half of every stored answer.
    'drop_response_xml_elements' => ['I_ZFLTB015', 'I_ZFLTB023', 'I_ZFLTB042', 'I_ZFLTB080', 'I_ZLMSDT017'],

    // `zfl-muda-status-ordem` alone runs ~30 thousand times a day, so the first
    // read looks back one day only, and a run may page further than Split
    // Fiscal's.
    'first_lookback_hours' => 24,
    'overlap_minutes'      => 10,
    'max_pages'            => 40,

    'refresh_cooldown_seconds' => 10,

    // A week — the longest period the board offers — rather than Digibee's ten
    // days: at this volume every day kept is tens of megabytes.
    'retention_days' => 7,
];
