@php
    // Built as a string: Blade's own line breaks would be the layout here.
    $out = [$digest->subject, ''];

    foreach ($digest->numbers as $number) {
        $out[] = "{$number['label']}: {$number['count']}" . ($number['before'] === null ? '' : " (antes: {$number['before']})");
    }

    foreach ($digest->sections as $section) {
        array_push($out, '', mb_strtoupper($section['title']) . " ({$section['total']})");

        foreach ($section['lines'] as $line) {
            $out[] = '- ' . implode(' | ', array_filter([$line['title'], $line['due'], $line['owners'] ?? $line['ownerless'], $line['where']]));
            $out[] = '  ' . $line['url'];
        }
    }

    foreach ($digest->review as $i => $row) {
        array_push($out, ...($i === 0 ? ['', 'PARA REVISAR'] : []), ...["- {$row['text']}"]);
    }

    array_push($out, '', "Abrir o Acompanhamento: {$boardUrl}");
@endphp
{!! implode("\n", $out) !!}
