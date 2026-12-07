{{-- App\Mail\WatchDigestMail. Tables and inline styles: Outlook draws little else. --}}
@php
    $font = "font-family:'Segoe UI',Arial,sans-serif;";
    $muted = $font . 'color:#5c7563;font-size:13px;line-height:19px;';
    $link = 'color:#1B4D2E;';
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $digest->subject }}</title>
</head>
<body style="margin:0;padding:0;background:#f7f7f8;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f7f7f8;"><tr><td align="center" style="padding:24px 12px;">
<table role="presentation" width="640" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:640px;background:#ffffff;border:1px solid #d9e1da;">
    <tr><td style="height:4px;background:#1B4D2E;font-size:0;line-height:0;">&nbsp;</td></tr>
    <tr><td style="padding:24px 28px 8px;{{ $font }}">
        <div style="font-size:22px;line-height:28px;font-weight:700;color:#0b0d10;">{{ $digest->weekly ? 'Resumo da semana' : 'Novidades do acompanhamento' }}</div>
        <div style="{{ $muted }}padding-top:4px;">{{ $digest->weekly ? 'O que os cadernos deixam por fazer.' : 'O que mudou desde o último e-mail.' }}</div>
    </td></tr>

    @if ($digest->numbers !== [])
        <tr><td style="padding:12px 28px 4px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:1px solid #d9e1da;">
                @foreach ($digest->numbers as $number)
                    <tr>
                        <td style="{{ $font }}padding:8px 0;border-bottom:1px solid #d9e1da;font-size:14px;"><a href="{{ $number['url'] }}" style="{{ $link }}text-decoration:none;">{{ $number['label'] }}</a></td>
                        <td align="right" style="{{ $font }}padding:8px 0;border-bottom:1px solid #d9e1da;font-size:16px;font-weight:700;color:#0b0d10;">{{ $number['count'] }}</td>
                        <td align="right" width="150" style="{{ $muted }}padding:8px 0;border-bottom:1px solid #d9e1da;">{{ $number['before'] === null ? '' : "antes: {$number['before']}" }}</td>
                    </tr>
                @endforeach
            </table>
        </td></tr>
    @endif

    @foreach ($digest->sections as $section)
        <tr><td style="padding:22px 28px 0;{{ $font }}font-size:16px;font-weight:700;color:#0b0d10;">{{ $section['title'] }} ({{ $section['total'] }})</td></tr>
        @foreach ($section['lines'] as $line)
            <tr><td style="padding:12px 28px 0;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td style="padding:0 0 12px;border-bottom:1px solid #e3e9e4;{{ $font }}">
                    <div style="font-size:15px;line-height:21px;font-weight:600;"><a href="{{ $line['url'] }}" style="color:#0b0d10;text-decoration:none;">{{ $line['title'] }}</a></div>
                    @if ($line['due'] || $line['owners'] || $line['ownerless'])
                        <div style="font-size:13px;line-height:20px;color:#384439;">
                            @if ($line['due'])
                                <span style="font-weight:600;color:{{ $line['overdue'] ? '#b23b3b' : '#0b0d10' }};">{{ $line['due'] }}</span>{{ $line['owners'] || $line['ownerless'] ? ' · ' : '' }}
                            @endif
                            @if ($line['owners'])
                                {{ $line['owners'] }}
                            @elseif ($line['ownerless'])
                                <span style="color:#b26a11;">{{ $line['ownerless'] }}</span>
                            @endif
                        </div>
                    @endif
                    @if ($line['where'])
                        <div style="{{ $muted }}"><a href="{{ $line['source'] }}" style="{{ $link }}">{{ $line['where'] }}</a></div>
                    @endif
                    @if ($line['quote'])
                        <div style="margin-top:8px;padding:8px 12px;background:#f2f5f2;border-left:3px solid #cfe0d4;font-size:13px;line-height:19px;color:#384439;">{!! nl2br(e($line['quote'])) !!}</div>
                    @endif
                    @foreach (['Se não for feito' => $line['impact'], 'O que fazer' => $line['steps'], 'Quem acionar' => $line['contacts']] as $heading => $quotes)
                        @if ($quotes !== [])
                            <div style="margin-top:8px;font-size:13px;line-height:19px;color:#384439;"><strong>{{ $heading }}:</strong><br>{!! nl2br(e(implode("\n", $quotes))) !!}</div>
                        @endif
                    @endforeach
                </td></tr></table>
            </td></tr>
        @endforeach
        @if ($section['total'] > count($section['lines']))
            <tr><td style="padding:10px 28px 0;{{ $font }}font-size:13px;"><a href="{{ $section['url'] }}" style="{{ $link }}">Ver mais {{ $section['total'] - count($section['lines']) }} no painel</a></td></tr>
        @endif
    @endforeach

    @if ($digest->weekly && $digest->review !== [])
        <tr><td style="padding:22px 28px 0;{{ $font }}font-size:16px;font-weight:700;color:#0b0d10;">Para revisar</td></tr>
        <tr><td style="padding:6px 28px 0;{{ $font }}font-size:14px;line-height:24px;">
            @foreach ($digest->review as $row)
                <a href="{{ $row['url'] }}" style="{{ $link }}">{{ $row['text'] }}</a><br>
            @endforeach
        </td></tr>
    @endif

    <tr><td style="padding:26px 28px;">
        <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td style="background:#1a201d;padding:11px 20px;"><a href="{{ $boardUrl }}" style="{{ $font }}font-size:14px;font-weight:600;color:#ffffff;text-decoration:none;">Abrir o Acompanhamento</a></td></tr></table>
    </td></tr>
    <tr><td style="padding:14px 28px 20px;border-top:1px solid #e3e9e4;{{ $muted }}font-size:12px;">O iSol lê os cadernos toda madrugada e cita o que está escrito neles. Se algo estiver errado, descarte o item no painel. O resumo sai toda segunda-feira; nos outros dias, só quando há novidade.</td></tr>
</table>
</td></tr></table>
</body>
</html>
