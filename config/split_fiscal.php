<?php

/*
|--------------------------------------------------------------------------
| Split Fiscal dashboard (`/split-fiscal`)
|--------------------------------------------------------------------------
|
| The five Digibee pipelines of the Split Fiscal integration, grouped into the
| business processes a non-technical reader recognises, and which system SENDS
| and which RECEIVES in each. See ppr/progress/done/split-fiscal-dashboard.md.
|
| Confirmed against the project's own API document ("Projeto Split • APIs de
| Integração Fiscal", 2026-12-02): the way out is SAP (CPI) → Digibee →
| Promob ERP and answers only with an ACK — the ERP has QUEUED the document,
| not posted it. The real result comes back later, asynchronously, through the
| `-retorno` pipelines (Promob ERP → Digibee → SAP CPI `/sps/ProcessInvoiceStatus`,
| contract RF05). The baixa de título (RF04) has no return pipeline.
|
*/

return [

    // How the board presents itself (App\Enums\DigibeeBoard::SplitFiscal).
    'title'              => 'Split Fiscal',
    'description'        => 'Acompanhe, quase em tempo real, as notas e títulos trocados entre o SAP e o Promob ERP pela Digibee: o que foi enviado, o que voltou e o que deu erro.',
    'search_placeholder' => 'Nota, pedido ou erro…',
    // Under every payload dialog: what the stored copy leaves out.
    'privacy_note' => 'Credenciais, CPF/CNPJ, e-mails e telefones aparecem mascarados, e o XML da nota não é guardado (só o tamanho).',

    // How a payload is read (App\Support\SplitFiscal\ExecutionReading):
    // `promob` is the Split Fiscal API contract's JSON (ExecutionOutcome).
    'reader' => 'promob',

    // Digibee environment the dashboard reads.
    'environment' => 'prod',

    // The systems a step can connect, left to right on the board. `logo` names
    // a case of x-split-fiscal.logo; `phrase` is how a sentence names it, with
    // its article ("o que a Promob devolveu à Digibee").
    'systems' => [
        'sap'     => ['name' => 'SAP', 'phrase' => 'o SAP', 'logo' => 'sap'],
        'digibee' => ['name' => 'Digibee', 'phrase' => 'a Digibee', 'logo' => 'digibee'],
        'promob'  => ['name' => 'Promob ERP', 'phrase' => 'a Promob', 'logo' => 'promob'],
    ],

    // Process → its steps, in the order they happen. Each step is ONE pipeline.
    //
    // `kind`: `ida` answers with the ERP's queueing ACK; `retorno` carries the
    // ERP's processing result IN ITS REQUEST (RF05: `success` + `message`), so
    // that request — not only the SAP CPI's answer — decides its outcome.
    //
    // `reference`: templates tried in order for the feed's "Referência"; the
    // first whose every `{field}` is found in the payload wins. Field names are
    // the contract's (sections 5–8 of the API document). "5600-98" is how the
    // ERP itself names a note in its errors ("Nota fiscal já importada! Nota:
    // 5600-98"), so a note reads number-série.
    'processes' => [
        'nota-entrada' => [
            'name'        => 'Nota fiscal de entrada (remessa)',
            'description' => 'O SAP envia a NF-e de remessa autorizada ou cancelada; o Promob ERP a coloca na fila para lançar ou excluir e devolve o resultado depois, pelo retorno.',
            'steps'       => [
                [
                    'pipeline'  => 'promoberp-nota-entrada', 'kind' => 'ida',
                    'label'     => 'Envio da nota', 'from' => 'sap', 'to' => 'promob',
                    'reference' => ['NF {invoiceNumber}-{invoiceSerie} · pedido {order}', 'NF {invoiceNumber}-{invoiceSerie}', 'Chave {invoiceAccessKey}'],
                ],
                [
                    'pipeline'  => 'promoberp-nota-entrada-retorno', 'kind' => 'retorno',
                    'label'     => 'Resultado do lançamento', 'from' => 'promob', 'to' => 'sap',
                    'reference' => ['Chave {invoiceAccessKey}'],
                ],
            ],
        ],
        'nota-servico' => [
            'name'        => 'Nota fiscal de serviço (NFS-e)',
            'description' => 'O SAP envia a NFS-e e suas parcelas; o Promob ERP a coloca na fila para importar ou cancelar (com as contas a receber) e devolve o resultado depois, pelo retorno.',
            'steps'       => [
                [
                    'pipeline'  => 'promoberp-nota-servico-status', 'kind' => 'ida',
                    'label'     => 'Envio da nota e do status', 'from' => 'sap', 'to' => 'promob',
                    'reference' => ['NF {invoiceNumber}-{invoiceSerie} · pedido {order}', 'NF {invoiceNumber}-{invoiceSerie}'],
                ],
                [
                    'pipeline'  => 'promoberp-nota-servico-status-retorno', 'kind' => 'retorno',
                    'label'     => 'Resultado da importação', 'from' => 'promob', 'to' => 'sap',
                    'reference' => ['Chave {invoiceAccessKey}'],
                ],
            ],
        ],
        'baixa-titulo' => [
            'name'        => 'Baixa de título',
            'description' => 'O SAP informa o pagamento de uma parcela; o Promob ERP dá baixa no título. Não há retorno: a resposta imediata é a única confirmação.',
            'steps'       => [
                [
                    'pipeline'  => 'promoberp-baixa-titulo', 'kind' => 'ida',
                    'label'     => 'Baixa do título', 'from' => 'sap', 'to' => 'promob',
                    'reference' => ['Pedido {order} · parcela {installment}', 'Pedido {order}'],
                ],
            ],
        ],
    ],

    // A payload key whose value is never stored, only described ("[omitido:
    // 48.211 caracteres]"). `xml` is the whole NF-e (`nfeProc`: recipient's
    // CPF/CNPJ, address, phone, as bare digits the redactor cannot recognise)
    // or the NFS-e as Base64 — opaque to the redactor and served on a magic
    // link. The full payload stays in "Logs Digibee" for whoever reads it.
    'omit_payload_keys' => ['xml'],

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
