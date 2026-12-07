<?php

namespace App\Support\Watch;

use App\Support\GitbookRenderer;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * A documentation page as numbered lines, for the watch's extraction.
 *
 * Read from the RENDERED html, like the search index, and for the same two
 * reasons: the anchors are the real ones, and a `{% secret %}` is already a
 * lock, so a protected value cannot get in. It does not reuse the index's own
 * text because that flattens a table into one run of words, and here a ROW is
 * the unit: who answers for a task is a cell of the task's row.
 *
 * Prose and tables become lines. Code and diagrams do not (sample payloads are
 * full of expiry dates), but code is still checked for clear-text credentials.
 * Every line goes through ClearTextSecrets before anything else sees it.
 */
final class PageReader
{
    public const PROTECTED = '[valor protegido]';

    /** How a list item's checkbox travels from the html to addProse(). */
    private const TICKED = '☑';

    private const UNTICKED = '☐';

    private const BLOCKS = ['p', 'div', 'ul', 'ol', 'li', 'table', 'pre', 'blockquote', 'aside', 'figure', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'section', 'details'];

    private const SKIPPED = ['svg', 'img', 'script', 'style', 'iframe', 'video', 'audio', 'hr'];

    /** @var list<WatchSection> */
    private array $sections = [];

    private int $next = 1;

    /** @return list<WatchSection> */
    public function read(string $title, string $markdown): array
    {
        $this->sections = [new WatchSection(null, $title)];
        $this->next = 1;

        $html = (new GitbookRenderer)->render($markdown);

        if (trim($html) === '') {
            return [];
        }

        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<meta http-equiv="Content-Type" content="text/html; charset=utf-8"><div id="ak-watch-root">' . $html . '</div>');
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($root = $dom->getElementById('ak-watch-root')) {
            $this->walk($root);
        }

        return array_values(array_filter(
            $this->sections,
            fn (WatchSection $section): bool => $section->lines !== [] || $section->exposed !== [],
        ));
    }

    private function walk(DOMNode $parent): void
    {
        $inline = '';

        foreach ($parent->childNodes as $node) {
            // Loose inline content between blocks reads as one paragraph.
            if (! $node instanceof DOMElement || ! $this->holdsBlocks($node)) {
                $inline .= $this->inlineText($node);

                continue;
            }

            $this->addProse($inline);
            $inline = '';
            $this->block($node);
        }

        $this->addProse($inline);
    }

    private function block(DOMElement $node): void
    {
        $name = strtolower($node->nodeName);
        $class = ' ' . $node->getAttribute('class') . ' ';

        if (str_contains($class, ' ak-uml') || $node->getAttribute('aria-hidden') === 'true') {
            return;
        }

        if (preg_match('/^h([1-6])$/', $name, $match) === 1) {
            $this->heading($node, (int) $match[1]);

            return;
        }

        match (true) {
            $name === 'pre'                       => $this->code($node),
            $name === 'table'                     => $this->table($node),
            str_contains($class, ' ak-doc-tabs ') => $this->tabs($node),
            default                               => $this->walk($node),
        };
    }

    private function heading(DOMElement $node, int $level): void
    {
        [$text, $exposed] = ClearTextSecrets::redact($this->collapse($this->inlineText($node)));
        $anchor = null;

        foreach ($node->getElementsByTagName('a') as $link) {
            if (str_contains($link->getAttribute('class'), 'heading-permalink')) {
                $anchor = $link->getAttribute('id') ?: null;
            }
        }

        // Without an anchor there is nothing to link to: an H4, or a heading the
        // renderer gave none, stays a line of the section it is in.
        if ($level <= 3 && $anchor !== null) {
            $this->sections[] = new WatchSection($anchor, $text);
            array_push($this->section()->exposed, ...$exposed);
        } else {
            array_push($this->section()->exposed, ...$exposed);
            $this->addProse($text);
        }
    }

    /** Each panel under its own tab's name: "PRD" and "QA" are often the only difference. */
    private function tabs(DOMElement $node): void
    {
        $labels = [];
        $panels = [];

        foreach ($node->getElementsByTagName('*') as $element) {
            match ($element->getAttribute('role')) {
                'tab'      => $labels[] = $this->collapse($element->textContent),
                'tabpanel' => $panels[] = $element,
                default    => null,
            };
        }

        foreach ($panels as $i => $panel) {
            $this->addProse(($labels[$i] ?? '') === '' ? '' : $labels[$i] . ':');
            $this->walk($panel);
        }
    }

    private function table(DOMElement $table): void
    {
        $headers = [];

        foreach ($table->getElementsByTagName('tr') as $row) {
            $cells = [];
            $isHeader = true;

            foreach ($row->childNodes as $cell) {
                if ($cell instanceof DOMElement && in_array(strtolower($cell->nodeName), ['td', 'th'], true)) {
                    $isHeader = $isHeader && strtolower($cell->nodeName) === 'th';
                    $cells[] = $this->collapse($this->inlineText($cell));
                }
            }

            if ($isHeader && $headers === []) {
                // Markdown has no table without a header, so a list of names and
                // values often has its first pair up here: `| Senha | … |`.
                $labels = $this->labels($cells);

                foreach ($cells as $cell) {
                    [$headers[], $exposed] = ClearTextSecrets::redact($cell, $labels);
                    array_push($this->section()->exposed, ...$exposed);
                }

                continue;
            }

            $this->addRow($headers, $cells);
        }
    }

    /**
     * @param  list<string>  $headers
     * @param  list<string>  $cells
     */
    private function addRow(array $headers, array $cells): void
    {
        $section = $this->section();
        $named = [];
        $labels = $this->labels($cells);

        foreach ($cells as $i => $cell) {
            if ($cell === '') {
                continue;
            }

            // A value is judged by its column and by its row's labels: the key may
            // sit under "API Key" or beside a cell that says "Senha".
            [$clean, $exposed] = ClearTextSecrets::redact($cell, ($headers[$i] ?? '') . ' ' . $labels);
            array_push($section->exposed, ...$exposed);

            $header = ($headers[$i] ?? '') !== '' ? $headers[$i] : 'Coluna ' . ($i + 1);
            // Two columns with one name: keep both.
            $named[isset($named[$header]) ? $header . ' ' . ($i + 1) : $header] = $clean;
        }

        if ($named === []) {
            return;
        }

        $text = implode(' | ', array_map(
            fn (string $header, string $cell): string => $header . ': ' . $cell,
            array_keys($named),
            $named,
        ));

        $section->lines[] = new WatchLine($this->next++, $text, $named);
    }

    /**
     * Only a short cell is a label ("Senha", "Token PRD"). A sentence that
     * mentions a secret says nothing about the value in the next column.
     *
     * @param  list<string>  $cells
     */
    private function labels(array $cells): string
    {
        return implode(' ', array_filter($cells, fn (string $cell): bool => mb_strlen($cell) <= 40));
    }

    private function code(DOMElement $pre): void
    {
        foreach (preg_split('/\R/u', $this->inlineText($pre)) ?: [] as $line) {
            array_push($this->section()->exposed, ...array_map(
                fn (string $hint): string => $hint . ', em código',
                ClearTextSecrets::redact($line)[1],
            ));
        }
    }

    private function addProse(string $text): void
    {
        $section = $this->section();

        foreach (preg_split('/\R/u', $text) ?: [] as $paragraph) {
            $paragraph = $this->collapse($paragraph);

            if ($paragraph === '') {
                continue;
            }

            $ticked = match (mb_substr($paragraph, 0, 1)) {
                self::TICKED   => true,
                self::UNTICKED => false,
                default        => null,
            };

            if ($ticked !== null) {
                $paragraph = trim(mb_substr($paragraph, 1));
            }

            if ($paragraph === '') {
                continue;
            }

            // Redacted whole, then split: the word that names the secret and the
            // value may end up in two sentences.
            [$clean, $exposed] = ClearTextSecrets::redact($paragraph);
            array_push($section->exposed, ...$exposed);

            // Only a ticked item says so: an open one reads as it always did.
            $clean = ($ticked === true ? WatchLine::DONE_PREFIX : '') . $clean;

            foreach (preg_split('/(?<=[.!?])\s+(?=[\p{Lu}"“(])/u', $clean) ?: [] as $sentence) {
                $section->lines[] = new WatchLine($this->next++, $sentence, ticked: $ticked);
            }
        }
    }

    private function holdsBlocks(DOMElement $node): bool
    {
        return in_array(strtolower($node->nodeName), self::BLOCKS, true);
    }

    private function inlineText(DOMNode $node): string
    {
        if ($node instanceof DOMText) {
            // A source newline is a space; only <br> breaks a line. Inside <pre>
            // the newlines are the content.
            return $this->insidePre($node) ? $node->data : (string) preg_replace('/\s+/u', ' ', $node->data);
        }

        if (! $node instanceof DOMElement) {
            return '';
        }

        $name = strtolower($node->nodeName);

        if ($name === 'br') {
            return "\n";
        }

        if ($name === 'input' && $node->getAttribute('type') === 'checkbox' && $this->opensListItem($node)) {
            return $node->hasAttribute('checked') ? self::TICKED : self::UNTICKED;
        }

        if (in_array($name, self::SKIPPED, true)
            || $node->getAttribute('aria-hidden') === 'true'
            || str_contains($node->getAttribute('class'), 'heading-permalink')) {
            return '';
        }

        if ($node->hasAttribute('data-ak-secret')) {
            return self::PROTECTED;
        }

        $text = '';

        foreach ($node->childNodes as $child) {
            $text .= $this->inlineText($child);
            // Blocks inside a cell or a card: their words must not run together.
            $text .= $child instanceof DOMElement && $this->holdsBlocks($child) ? ' ' : '';
        }

        return $text;
    }

    /** `<li><input>`, or `<li><p><input>` in a list with blank lines between its items. */
    private function opensListItem(DOMElement $input): bool
    {
        $parent = $input->parentNode;

        return strtolower((string) $parent?->nodeName) === 'li'
            || (strtolower((string) $parent?->nodeName) === 'p' && strtolower((string) $parent->parentNode?->nodeName) === 'li');
    }

    private function insidePre(DOMNode $node): bool
    {
        for ($parent = $node->parentNode; $parent !== null; $parent = $parent->parentNode) {
            if (strtolower($parent->nodeName) === 'pre') {
                return true;
            }
        }

        return false;
    }

    private function section(): WatchSection
    {
        return $this->sections[count($this->sections) - 1];
    }

    private function collapse(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
