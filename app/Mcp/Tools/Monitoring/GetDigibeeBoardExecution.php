<?php

namespace App\Mcp\Tools\Monitoring;

use App\Mcp\Actor;
use App\Mcp\Support\Arguments;
use App\Mcp\ToolResult;
use App\Models\SplitFiscalExecution;
use App\Support\SplitFiscal\SplitFiscalFlows;

/**
 * One execution of a board with what was sent and what came back — the
 * payload dialog, as stored: already redacted (credentials; personal data
 * too on Split Fiscal, the shareable board), the address, headers, NF-e XML
 * and echoed tables never kept. Given compact (no re-indentation), since a
 * model reads it whole and every space is a token.
 *
 * The board is asked for and checked, like the screen's 404: a board's tool
 * must not open another board's payloads.
 */
class GetDigibeeBoardExecution extends BoardTool
{
    /** Characters per payload; past it the payload is cut and says so. */
    public const PAYLOAD_LIMIT = 60_000;

    public function name(): string
    {
        return 'get_digibee_board_execution';
    }

    public function title(): string
    {
        return 'Execução de um painel Digibee';
    }

    public function description(): string
    {
        return <<<'TXT'
        Abre uma execução de um painel "Monitoramento Digibee" (split-fiscal, svl-erp ou vtex)
        pelo "execution_key" que get_digibee_board lista: a leitura do painel (resultado, mensagem,
        referência, destino) e o que foi enviado ("request") e o que voltou ("response"),
        como estão guardados.

        As credenciais já estão mascaradas nos payloads; no Split Fiscal (que tem link
        público) também CPF/CNPJ, e-mails e telefones. Os payloads não trazem o que o painel nunca guarda: no SVL ⇄ ERP o endereço de entrega, os
        cabeçalhos HTTP e as tabelas que a resposta repete; no vtex os cabeçalhos HTTP;
        no Split Fiscal o XML da nota.
        "[omitido]" marca o que foi retirado. Para o log completo da execução na
        Digibee, use get_digibee_execution com o "execution_key", quando disponível.
        TXT;
    }

    public function inputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'board'         => ['type' => 'string', 'enum' => self::boardKeys(), 'description' => 'O painel da execução.'],
                'execution_key' => ['type' => 'string', 'description' => 'A chave da execução na Digibee, como listada por get_digibee_board.'],
            ],
            'required' => ['board', 'execution_key'],
        ];
    }

    public function handle(array $arguments, Actor $actor): ToolResult
    {
        $args = new Arguments($arguments);
        $board = self::board($args->required('board'));

        if ($board === null) {
            return ToolResult::failure('Painel desconhecido. Use um de: ' . implode(', ', self::boardKeys()) . '.');
        }

        $key = $args->required('execution_key');
        $execution = SplitFiscalExecution::query()->where('execution_key', $key)->first();

        if ($execution === null || ! $execution->belongsToBoard($board)) {
            return ToolResult::failure("Nenhuma execução \"{$key}\" no painel {$board->value}. Use get_digibee_board para listar as execuções e suas chaves; "
                . 'a cópia do painel guarda poucos dias, e get_digibee_execution lê a Digibee direto, quando disponível.');
        }

        $step = SplitFiscalFlows::step($board, $execution->pipeline);

        return ToolResult::json(GetDigibeeBoard::execution($board, $execution) + array_filter([
            'from' => $step ? SplitFiscalFlows::system($board, $step['from'])['name'] : null,
            'to'   => $step ? SplitFiscalFlows::system($board, $execution->destination ?? $step['to'])['name'] : null,
        ]) + [
            'request'  => self::payload($execution->request),
            'response' => self::payload($execution->response),
        ]);
    }

    /** @return array{content: ?string, truncated: bool} */
    private static function payload(?string $payload): array
    {
        if ($payload === null || $payload === '') {
            return ['content' => null, 'truncated' => false];
        }

        $truncated = mb_strlen($payload) > self::PAYLOAD_LIMIT;

        return ['content' => $truncated ? mb_substr($payload, 0, self::PAYLOAD_LIMIT) : $payload, 'truncated' => $truncated];
    }
}
