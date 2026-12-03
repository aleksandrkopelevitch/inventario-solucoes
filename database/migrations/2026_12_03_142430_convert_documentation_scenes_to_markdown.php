<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * A data migration, run once on deploy: the animated scenes
 * (`{% scene %}` … `{% endscene %}`) were retired on 2026-12-03 — the UML
 * diagram, animated, is the one figure a page draws — and the renderer no
 * longer knows the notation, so a scene left in a page would print as raw
 * `{% step %}` lines. Each one becomes the Markdown its text already was on a
 * reader without JavaScript: the steps a numbered list, a tree a nested list,
 * a timeline a list, "antes → depois" and a comparison a table, the caption a
 * bold line above. The words are the documentation; only the animation goes.
 *
 * Self-contained on purpose: the scene classes it would otherwise reuse were
 * deleted with the feature, and a migration must still run on a fresh
 * database long after that.
 *
 * Nothing to undo: the figure it stood for no longer exists.
 */
return new class extends Migration
{
    /** A comparison value's leading mark (the retired GitbookRenderer::MARK_PREFIXES), as a glyph. */
    private const MARKS = ['+' => '✅', '~' => '🟡', '-' => '❌', '·' => ''];

    private const STATUSES = ['done' => 'concluído', 'current' => 'agora', 'planned' => 'previsto'];

    public function up(): void
    {
        $this->convertColumn('documentation_pages', 'documentation');

        // Two other places hold a page's body and can put it back: an Assiste
        // IA draft still waiting to be reviewed (stored with its blocks already
        // restored) and the before/after of an MCP write, which "Reverter"
        // writes back. Converted the same way, so a draft applied or a write
        // reverted after the deploy brings no raw scene with it — and the
        // revert's "unchanged since" check still holds, since the page and the
        // write's `after` changed alike.
        $this->convertColumn('documentation_chat_messages', 'draft');
        $this->convertColumn('documentation_chat_messages', 'existing_content');

        DB::table('mcp_writes')->select(['id', 'before', 'after'])->lazyById()->each(function (object $write): void {
            $changes = [];

            foreach (['before', 'after'] as $column) {
                // `encrypted:array` (McpWrite): a row this key cannot read is
                // one the app cannot read either, and is left as it is.
                $fields = $write->{$column} === null ? null : rescue(fn () => json_decode(Crypt::decryptString($write->{$column}), true), null, false);
                $body = $fields['documentation'] ?? null;

                if (is_string($body) && str_contains($body, 'endscene') && ($converted = $this->convert($body)) !== $body) {
                    $fields['documentation'] = $converted;
                    $changes[$column] = Crypt::encryptString(json_encode($fields));
                }
            }

            if ($changes !== []) {
                DB::table('mcp_writes')->where('id', $write->id)->update($changes);
            }
        });
    }

    private function convertColumn(string $table, string $column): void
    {
        DB::table($table)
            ->select(['id', $column])
            ->where($column, 'like', '%endscene%')
            ->lazyById()
            ->each(function (object $row) use ($table, $column): void {
                $converted = $this->convert($row->{$column});

                if ($converted !== $row->{$column}) {
                    DB::table($table)->where('id', $row->id)->update([$column => $converted]);
                }
            });
    }

    public function down(): void {}

    /** The body with every scene replaced by its Markdown; everything else byte for byte. */
    private function convert(string $body): string
    {
        $eol = str_contains($body, "\r\n") ? "\r\n" : "\n";
        $lines = explode($eol, $body);
        $out = [];
        $fence = null;

        for ($i = 0, $n = count($lines); $i < $n; $i++) {
            $trimmed = trim($lines[$i]);

            // Inside a code fence nothing is a scene — a page may be ABOUT the notation.
            if ($fence !== null) {
                $fence = str_starts_with($trimmed, $fence) ? null : $fence;
                $out[] = $lines[$i];

                continue;
            }

            if (preg_match('/^(```|~~~)/', $trimmed, $f)) {
                $fence = $f[1];
                $out[] = $lines[$i];

                continue;
            }

            if (! preg_match('/^(\s*)\{%\s*scene\b\s*(.*?)\s*%\}$/', rtrim($lines[$i]), $m)) {
                $out[] = $lines[$i];

                continue;
            }

            $inner = [];
            for ($i++; $i < $n && ! preg_match('/^\{%\s*endscene\s*%\}$/', trim($lines[$i])); $i++) {
                $inner[] = $lines[$i];
            }

            $markdown = $this->markdown($this->attrs($m[2]), $inner);

            if ($markdown === []) {
                continue;
            }

            // A block of its own: a blank line on each side, never two.
            if ($out !== [] && trim(end($out)) !== '') {
                $out[] = '';
            }

            foreach ($markdown as $line) {
                $out[] = $line === '' ? '' : $m[1] . $line;
            }

            if (isset($lines[$i + 1]) && trim($lines[$i + 1]) !== '') {
                $out[] = '';
            }
        }

        return implode($eol, $out);
    }

    /**
     * @param  array<string, string>  $attrs
     * @param  list<string>  $inner
     * @return list<string>
     */
    private function markdown(array $attrs, array $inner): array
    {
        $rows = $this->rows($inner);

        // Every kind of row present, whatever the `type` says — the renderer
        // printed the text of any row it found, so a hand-edited scene whose
        // rows did not match its type still loses nothing here.
        $lines = [];
        foreach ([
            $this->steps($rows['step']),
            $this->beforeAfter($rows['change'], $attrs),
            $this->tree($rows['node']),
            $this->compare($rows['option'], $rows['criterion']),
            $this->timeline($rows['event']),
        ] as $part) {
            if ($part !== []) {
                $lines = $lines === [] ? $part : [...$lines, '', ...$part];
            }
        }

        $caption = $this->clean($attrs['caption'] ?? '');

        return $lines !== [] && $caption !== '' ? ['**' . $caption . '**', '', ...$lines] : $lines;
    }

    /**
     * Every row tag of a scene, with its attributes and — for the three that
     * carry one — its body lines.
     *
     * @param  list<string>  $lines
     * @return array<string, list<array<string, mixed>>>
     */
    private function rows(array $lines): array
    {
        $rows = ['step' => [], 'event' => [], 'criterion' => [], 'option' => [], 'node' => [], 'change' => []];

        for ($i = 0, $n = count($lines); $i < $n; $i++) {
            if (! preg_match('/^\{%\s*(step|event|criterion|option|node|change)\b\s*(.*?)\s*%\}$/', trim($lines[$i]), $m)) {
                continue;
            }

            $row = $this->attrs($m[2]);

            if (in_array($m[1], ['step', 'event', 'criterion'], true)) {
                $row['body'] = [];
                for ($i++; $i < $n && ! preg_match('/^\{%\s*end' . $m[1] . '\s*%\}$/', trim($lines[$i])); $i++) {
                    if (trim($lines[$i]) !== '') {
                        $row['body'][] = trim($lines[$i]);
                    }
                }
            }

            $rows[$m[1]][] = $row;
        }

        return $rows;
    }

    /** @return list<string> */
    private function steps(array $steps): array
    {
        $lines = [];

        foreach ($steps as $step) {
            $item = $this->item($step['title'] ?? '', implode(' ', $step['body']));

            if ($item !== '') {
                $lines[] = (count($lines) + 1) . '. ' . $item;
            }
        }

        return $lines;
    }

    /** @return list<string> */
    private function tree(array $nodes): array
    {
        $lines = [];
        $previous = -1;

        foreach ($nodes as $node) {
            $label = $this->clean($node['label'] ?? '');

            if ($label === '') {
                continue;
            }

            // The outline as the renderer repaired it: no jump of more than
            // one level, nothing past level 2.
            $level = max(0, min((int) ($node['level'] ?? 1), $previous + 1, 2));
            $previous = $level;
            $lines[] = str_repeat('  ', $level) . '- ' . $this->item($label, $node['detail'] ?? '');
        }

        return $lines;
    }

    /** @return list<string> */
    private function timeline(array $events): array
    {
        $lines = [];

        foreach ($events as $event) {
            $when = $this->clean($event['when'] ?? '');
            $title = $this->clean($event['title'] ?? '');
            $detail = $this->clean(implode(' ', $event['body']));

            if ($when === '' && $title === '') {
                continue;
            }

            $status = self::STATUSES[$event['status'] ?? ''] ?? null;
            $lines[] = '- ' . implode(' — ', array_filter([$when !== '' ? "**{$when}**" : '', $title]))
                . ($status ? " _({$status})_" : '')
                . ($detail !== '' ? ": {$detail}" : '');
        }

        return $lines;
    }

    /** @return list<string> */
    private function beforeAfter(array $changes, array $attrs): array
    {
        $from = $this->clean($attrs['from'] ?? '') ?: 'Antes';
        $to = $this->clean($attrs['to'] ?? '') ?: 'Depois';
        $rows = [];

        foreach ($changes as $change) {
            $before = $this->clean($change['before'] ?? '');
            $after = $this->clean($change['after'] ?? '');

            if ($before === '' && $after === '') {
                continue;
            }

            $rows[] = $this->row([
                '**' . $this->clean($change['aspect'] ?? '') . '**',
                $before !== '' ? $before : '_não existia_',
                $after !== '' ? $after : '_deixa de existir_',
            ]);
        }

        return $rows === [] ? [] : [$this->row(['Aspecto', $from, $to]), '|---|---|---|', ...$rows];
    }

    /** @return list<string> */
    private function compare(array $options, array $criteria): array
    {
        $options = array_values(array_filter($options, fn (array $option) => $this->clean($option['name'] ?? '') !== ''));
        $criteria = array_values(array_filter($criteria, fn (array $criterion) => $this->clean($criterion['name'] ?? '') !== ''));

        if ($options === [] || $criteria === []) {
            return [];
        }

        $head = ['Critério'];
        foreach ($options as $option) {
            $head[] = implode(' — ', array_filter([$this->clean($option['name']), $this->clean($option['detail'] ?? '')]))
                . (($option['highlight'] ?? '') === 'true' ? ' _(recomendada)_' : '');
        }

        $lines = [$this->row($head), '|' . str_repeat('---|', count($head))];

        foreach ($criteria as $criterion) {
            $cells = ['**' . $this->clean($criterion['name']) . '**'];

            foreach (array_keys($options) as $k) {
                $value = $criterion['body'][$k] ?? '';
                $mark = mb_substr($value, 0, 1);
                $cells[] = array_key_exists($mark, self::MARKS)
                    ? trim(self::MARKS[$mark] . ' ' . $this->clean(mb_substr($value, 1)))
                    : $this->clean($value);
            }

            $lines[] = $this->row($cells);
        }

        return $lines;
    }

    private function item(string $title, string $detail): string
    {
        $title = $this->clean($title);
        $detail = $this->clean($detail);

        return implode(' — ', array_filter([$title !== '' ? "**{$title}**" : '', $detail]));
    }

    /** @param  list<string>  $cells */
    private function row(array $cells): string
    {
        return '| ' . implode(' | ', array_map(fn (string $cell) => str_replace('|', '\|', $cell), $cells)) . ' |';
    }

    private function clean(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /** @return array<string, string> */
    private function attrs(string $raw): array
    {
        preg_match_all('/(\w+)="([^"]*)"/', $raw, $m, PREG_SET_ORDER);

        return collect($m)->mapWithKeys(fn (array $pair): array => [$pair[1] => trim(html_entity_decode($pair[2], ENT_QUOTES))])->all();
    }
};
