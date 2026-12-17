<?php

namespace App\Support\SplitFiscal;

use App\Enums\DigibeeBoard;
use App\Models\SplitFiscalExecution;
use App\Services\SplitFiscal\SplitFiscalBoard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\LazyCollection;

/**
 * One pipeline's REQUEST fields as a table, one execution per row, under the
 * board's own filters ("Últimas execuções") — the VTEX board's price updates
 * (`evt-send-preco-vtex`, one call per SKU and store that
 * `api-integra-estoque-preco` fans out), read on screen and exported as CSV.
 *
 * Declared in the board's config (`tables`): the pipeline, a title, and the
 * columns as dot paths into the stored request (`_delta.valor.price`). The
 * request is the one the database holds, so already redacted.
 */
final class BoardTable
{
    /** Rows per screen page; the CSV has them all. */
    public const PER_PAGE = 100;

    /**
     * @param  array<string, array{label: string, decimal: bool}>  $columns  path => column
     */
    private function __construct(
        public readonly DigibeeBoard $board,
        public readonly string $key,
        public readonly string $title,
        public readonly string $description,
        public readonly string $pipeline,
        public readonly array $columns,
    ) {}

    /** @return array<string, self> the board's tables, by key */
    public static function all(DigibeeBoard $board): array
    {
        $tables = [];

        foreach ((array) $board->config('tables', []) as $key => $table) {
            $columns = [];

            foreach ((array) $table['columns'] as $path => $column) {
                $column = is_array($column) ? $column : ['label' => $column];
                $columns[$path] = ['label' => (string) ($column['label'] ?? $path), 'decimal' => (bool) ($column['decimal'] ?? false)];
            }

            $tables[$key] = new self($board, $key, (string) $table['title'], (string) ($table['description'] ?? ''), (string) $table['pipeline'], $columns);
        }

        return $tables;
    }

    public static function find(DigibeeBoard $board, string $key): ?self
    {
        return self::all($board)[$key] ?? null;
    }

    /**
     * The feed's query — every filter of "Últimas execuções" — narrowed to
     * the table's pipeline, with the request it reads. Newest first.
     */
    public function query(SplitFiscalBoard $filters): Builder
    {
        return $filters->executions()
            ->addSelect('request')
            ->where('pipeline', $this->pipeline);
    }

    /** Excel's last row, less the header: past it a CSV opens cut, without a word. */
    public const CSV_MAX_ROWS = 1_048_575;

    /**
     * Every row for the CSV, newest first, up to `CSV_MAX_ROWS`, in chunks by
     * id: VTEX's price updates are ~2 million a day since every execution is
     * read (2026-12-17), and a keyset walk neither holds them all nor repeats
     * a row the sync inserts meanwhile.
     *
     * @return LazyCollection<int, SplitFiscalExecution>
     */
    public function each(SplitFiscalBoard $filters): LazyCollection
    {
        return $this->query($filters)->reorder()->lazyByIdDesc(1000)->take(self::CSV_MAX_ROWS);
    }

    /**
     * One execution's cells, in column order. A field is read at the top of the
     * request, or inside a REST trigger's `body`. A decimal the SAP writes with
     * a point ("5.900", 5.9) is written with a comma: what the board's readers
     * mean, and what Excel in PT-BR does not misread as 5900.
     *
     * @return list<string>
     */
    public function cells(SplitFiscalExecution $execution): array
    {
        $request = json_decode((string) $execution->request, true);
        $request = is_array($request) ? $request : [];

        $cells = [];

        foreach ($this->columns as $path => $column) {
            $value = Arr::get($request, $path) ?? Arr::get($request, 'body.' . $path);
            $value = is_array($value) ? (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : trim((string) $value);

            if ($column['decimal'] && preg_match('/^-?\d+\.\d+$/', $value) === 1) {
                $value = str_replace('.', ',', $value);
            }

            $cells[] = $value;
        }

        return $cells;
    }

    /** @return list<string> the CSV header: when, outcome, then the fields */
    public function header(): array
    {
        return ['Data/hora', 'Situação', ...array_column($this->columns, 'label')];
    }

    /** @return list<string> one CSV line */
    public function line(SplitFiscalExecution $execution): array
    {
        return [SplitFiscalDisplay::local($execution->executed_at, 'd/m/Y H:i:s'), $execution->outcome->label(), ...$this->cells($execution)];
    }

    public function filename(SplitFiscalBoard $filters): string
    {
        return $this->key . '-' . SplitFiscalDisplay::local($filters->to, 'Y-m-d-His') . '.csv';
    }
}
