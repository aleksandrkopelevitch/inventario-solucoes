<?php

namespace App\Mcp\Tools\Monitoring;

use App\Enums\DigibeeBoard;
use App\Mcp\Actor;
use App\Mcp\Support\Arguments;
use App\Mcp\ToolResult;
use App\Models\SplitFiscalExecution;
use App\Services\SplitFiscal\SplitFiscalBoard;
use App\Support\SplitFiscal\SplitFiscalFlows;

/**
 * One "Monitoramento Digibee" board as its screen shows it: freshness, the
 * totals, each process and step with its numbers and main errors, and the
 * feed — the same `SplitFiscalBoard` the page renders, with the same filters,
 * so a model and a person looking at `/svl-erp?status=error` read the same
 * executions.
 */
class GetDigibeeBoard extends BoardTool
{
    public const DEFAULT_LIMIT = 25;

    public const MAX_LIMIT = 100;

    public function name(): string
    {
        return 'get_digibee_board';
    }

    public function title(): string
    {
        return 'Painel de monitoramento Digibee';
    }

    public function description(): string
    {
        $boards = self::boardLines();
        $max = self::MAX_LIMIT;

        return <<<TXT
        Lê um painel "Monitoramento Digibee" do iSol, exatamente como a tela mostra:
        quando foi a última leitura, os totais do período (sucesso, erro, sem
        confirmação, taxa de sucesso), cada processo e etapa (pipeline) com seus números,
        tempo médio e principais erros nas palavras do ERP, e as últimas execuções.

        Painéis:
        {$boards}

        Os dados vêm da cópia local que o iSol sincroniza da Digibee a cada 5 minutos,
        já interpretados: no SVL ⇄ ERP uma recusa do ERP chega como HTTP 200 com
        E_RESULTADO NOK e aqui já aparece como "error", com a mensagem em "detail"; cada
        execução diz o ERP que a atendeu ("destination": "sap" para lojas até 1999,
        "viasoft" para 2000+). Os payloads ficam guardados com as credenciais mascaradas
        (no Split Fiscal, também CPF/CNPJ, e-mails e telefones); abra um com
        get_digibee_board_execution pelo "execution_key".

        Filtros (os mesmos da tela): period (24h, 3d, 7d), process, status (error,
        unknown, success), destination (só no SVL ⇄ ERP) e search (pedido, nota, ordem,
        loja ou trecho da mensagem de erro). "executions" vem da mais nova para a mais
        antiga, até {$max} por chamada; use offset para continuar.

        A cópia guarda poucos dias (7 no SVL ⇄ ERP, 3 no VTEX). No VTEX, estoque e preço
        (~4 milhões de execuções por dia) guardam as execuções uma a uma só por 24 horas:
        os totais e os processos cobrem o período todo, "executions" só o último dia.
        Para algo mais antigo, para uma pipeline fora dos painéis ou para o log completo
        de uma execução, use as ferramentas de log da Digibee (search_digibee_logs,
        get_digibee_execution), quando disponíveis.
        TXT;
    }

    public function inputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'board'       => ['type' => 'string', 'enum' => self::boardKeys(), 'description' => 'Qual painel.'],
                'period'      => ['type' => 'string', 'enum' => array_keys(SplitFiscalBoard::PERIODS), 'description' => 'Período, padrão 24h.'],
                'process'     => ['type' => 'string', 'description' => 'Chave de um processo do painel (veja "processes" numa chamada sem filtro). Vazio: todos.'],
                'status'      => ['type' => 'string', 'enum' => array_keys(SplitFiscalBoard::STATUSES), 'description' => 'Padrão all.'],
                'destination' => ['type' => 'string', 'description' => 'Só no svl-erp: "sap" ou "viasoft".'],
                'search'      => ['type' => 'string', 'description' => 'Texto na referência (pedido, nota, ordem, loja) ou na mensagem de erro. Sem diferença de acentos e maiúsculas.'],
                'limit'       => ['type' => 'integer', 'minimum' => 0, 'maximum' => self::MAX_LIMIT, 'description' => 'Quantas execuções listar, padrão ' . self::DEFAULT_LIMIT . '. 0 traz só o resumo.'],
                'offset'      => ['type' => 'integer', 'minimum' => 0, 'description' => 'Quantas execuções pular, para continuar uma lista.'],
            ],
            'required' => ['board'],
        ];
    }

    public function handle(array $arguments, Actor $actor): ToolResult
    {
        $args = new Arguments($arguments);
        $digibeeBoard = self::board($args->required('board'));

        if ($digibeeBoard === null) {
            return ToolResult::failure('Painel desconhecido. Use um de: ' . implode(', ', self::boardKeys()) . '.');
        }

        $period = $args->string('period') ?? '24h';
        $status = $args->string('status') ?? 'all';
        $process = $args->string('process');
        $destination = $args->string('destination');
        $search = trim((string) $args->string('search'));

        $processes = SplitFiscalFlows::processes($digibeeBoard);
        $destinations = SplitFiscalFlows::destinations($digibeeBoard);

        $refused = match (true) {
            ! isset(SplitFiscalBoard::PERIODS[$period])                   => 'Período inválido. Use: ' . implode(', ', array_keys(SplitFiscalBoard::PERIODS)) . '.',
            ! isset(SplitFiscalBoard::STATUSES[$status])                  => 'Status inválido. Use: ' . implode(', ', array_keys(SplitFiscalBoard::STATUSES)) . '.',
            $process !== null && ! isset($processes[$process])            => 'Processo inválido neste painel. Use: ' . implode(', ', array_keys($processes)) . '.',
            $destination !== null && ! isset($destinations[$destination]) => $destinations === []
                ? 'Este painel não separa por destino.'
                : 'Destino inválido. Use: ' . implode(', ', array_keys($destinations)) . '.',
            mb_strlen($search) > 120 => 'A busca tem no máximo 120 caracteres.',
            default                  => null,
        };

        if ($refused !== null) {
            return ToolResult::failure($refused);
        }

        $board = new SplitFiscalBoard(
            digibeeBoard: $digibeeBoard,
            period: $period,
            process: $process,
            status: $status,
            destination: $destination,
            reference: $search === '' ? null : $search,
        );

        $limit = $args->int('limit', self::DEFAULT_LIMIT, 0, self::MAX_LIMIT);
        $offset = $args->int('offset', 0, 0, PHP_INT_MAX);

        return ToolResult::json($this->present($board, $limit, $offset));
    }

    /** @return array<string, mixed> */
    private function present(SplitFiscalBoard $board, int $limit, int $offset): array
    {
        $digibeeBoard = $board->digibeeBoard;
        $lastSync = $board->lastSync();
        $lastSucceeded = $board->lastSucceeded();

        // One row past the slice says whether there is more, without a count
        // over a week of ~40 thousand executions a day.
        $rows = $limit > 0 ? $board->executions()->skip($offset)->take($limit + 1)->get() : collect();

        return [
            'board'  => $digibeeBoard->value,
            'title'  => $digibeeBoard->title(),
            'url'    => route($digibeeBoard->route('index'), $board->filters()),
            'period' => [
                'key'   => $board->period,
                'label' => SplitFiscalBoard::PERIODS[$board->period][0],
                'from'  => self::at($board->from),
                'to'    => self::at($board->to),
            ],
            'filters'   => $board->filters(),
            'freshness' => [
                'last_successful_read' => self::at($lastSucceeded?->finished_at),
                'read_up_to'           => self::at($lastSucceeded?->window_to),
                'last_read_error'      => $lastSync !== null && $lastSync->error !== null ? $lastSync->error : null,
                'note'                 => 'Lida da Digibee a cada 5 minutos; o que aconteceu depois de read_up_to ainda não está aqui.',
            ],
            'totals'       => $board->totals(),
            'systems'      => $this->systems($board),
            'destinations' => SplitFiscalFlows::destinations($digibeeBoard) ?: null,
            'processes'    => $this->processes($board),
            'executions'   => [
                'offset'   => $offset,
                'has_more' => $rows->count() > $limit,
                'items'    => $rows->take($limit)->map(fn (SplitFiscalExecution $execution) => self::execution($digibeeBoard, $execution))->values()->all(),
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private function systems(SplitFiscalBoard $board): array
    {
        $systems = [];

        foreach ($board->systems() as $key => $numbers) {
            $systems[$key] = ['name' => SplitFiscalFlows::system($board->digibeeBoard, $key)['name']]
                + ($key === 'digibee'
                    ? ['executions' => $numbers['total'], 'errors' => $numbers['errors']]
                    : ['sent' => $numbers['sent'], 'received' => $numbers['received']] + ($numbers['by'] !== [] ? ['received_by_destination' => $numbers['by']] : []));
        }

        return $systems;
    }

    /** @return list<array<string, mixed>> */
    private function processes(SplitFiscalBoard $board): array
    {
        return array_map(fn (array $process) => [
            'key'         => $process['key'],
            'name'        => $process['name'],
            'description' => $process['description'] ?: null,
            'steps'       => array_map(fn (array $step, array $stats) => array_filter([
                'pipeline'       => $step['pipeline'],
                'label'          => $step['label'],
                'kind'           => $step['kind'],
                'from'           => $step['from'],
                'to'             => $step['to'],
                'total'          => $stats['total'],
                'success'        => $stats['success'],
                'error'          => $stats['error'],
                'unknown'        => $stats['unknown'],
                'avg_ms'         => $stats['avg_ms'],
                'last_at'        => self::at($stats['last_at']),
                'last_outcome'   => $stats['last_outcome']?->value,
                'top_errors'     => $stats['errors'],
                'by_destination' => $stats['destinations'] ?: null,
            ], fn ($value) => $value !== null), $process['steps'], $process['stats']),
        ], $board->processes());
    }

    /** @return array<string, mixed> one feed row, without its payloads */
    public static function execution(DigibeeBoard $board, SplitFiscalExecution $execution): array
    {
        $step = SplitFiscalFlows::step($board, $execution->pipeline);

        return array_filter([
            // The Digibee execution key, not the row id: a payload carries no
            // numeric id (mcp-server.md), and this key also opens the full
            // log with get_digibee_execution.
            'execution_key'    => $execution->execution_key,
            'executed_at'      => self::at($execution->executed_at),
            'pipeline'         => $execution->pipeline,
            'pipeline_version' => $execution->pipeline_version,
            'step'             => $step['label'] ?? null,
            'process'          => $step['process'] ?? null,
            'outcome'          => $execution->outcome->value,
            'outcome_label'    => $execution->outcome->label(),
            'destination'      => $execution->destination,
            'status_code'      => $execution->status_code,
            'elapsed_ms'       => $execution->elapsed_ms,
            'reference'        => $execution->reference,
            'detail'           => $execution->detail,
        ], fn ($value) => $value !== null);
    }
}
