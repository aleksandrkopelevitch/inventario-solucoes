{{-- The systems of the monitoring boards, redrawn as inline SVG — Split
     Fiscal's from the marks the user supplied (2026-12-02), SVL ⇄ ERP's as
     plain wordmarks (the SVL is Leo's own, in Leo's green; "ERP" stands for
     both ERPs, and each execution shows the SAP or Viasoft mark of the one
     its store is served by), the VTEX board's VTEX and BigQuery as plain
     wordmarks in their own colours — simplified, so they stay
     crisp at 24px and cost no request. `mark` is the symbol alone (lanes,
     feed rows); `full` adds the wordmark (the systems strip). --}}
@props(['system', 'variant' => 'mark'])
@php
    // A gradient id per instance: a page shows the SAP mark many times, and an
    // id defined inside a hidden copy can leave the others unpainted.
    $gradient = 'sf-sap-' . \Illuminate\Support\Str::random(8);
@endphp

@switch($system)
    @case('sap')
        @if ($variant === 'full')
            <svg viewBox="0 0 204 100" role="img" aria-label="SAP" {{ $attributes->merge(['class' => 'h-10 w-auto']) }}>
                <defs>
                    <linearGradient id="{{ $gradient }}" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0" stop-color="#00b8f1" />
                        <stop offset="1" stop-color="#0a6ab6" />
                    </linearGradient>
                </defs>
                <polygon points="0,0 204,0 106,100 0,100" fill="url(#{{ $gradient }})" />
                <text x="9" y="74" fill="#fff" font-family="Arial, Helvetica, sans-serif" font-size="64" font-weight="900" letter-spacing="-3">SAP</text>
            </svg>
        @else
            <svg viewBox="0 0 120 60" role="img" aria-label="SAP" {{ $attributes->merge(['class' => 'h-6 w-auto']) }}>
                <defs>
                    <linearGradient id="{{ $gradient }}" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0" stop-color="#00b8f1" />
                        <stop offset="1" stop-color="#0a6ab6" />
                    </linearGradient>
                </defs>
                <polygon points="0,0 120,0 62,60 0,60" fill="url(#{{ $gradient }})" />
                <text x="5" y="44" fill="#fff" font-family="Arial, Helvetica, sans-serif" font-size="38" font-weight="900" letter-spacing="-2">SAP</text>
            </svg>
        @endif
        @break

    @case('digibee')
        <svg viewBox="{{ $variant === 'full' ? '0 0 300 100' : '0 0 100 100' }}" role="img" aria-label="Digibee" {{ $attributes->merge(['class' => $variant === 'full' ? 'h-10 w-auto' : 'h-7 w-auto']) }}>
            {{-- The hexagonal cube, with the white arrow cut through it. --}}
            <polygon points="50,4 92,28 92,72 50,96 8,72 8,28" fill="#6c1cf2" />
            <polygon points="8,28 50,52 50,96 8,72" fill="#5612cf" />
            <polygon points="20,40 52,57 20,74 20,62 33,57 20,52" fill="#fff" />
            @if ($variant === 'full')
                <text x="110" y="70" fill="#0b0d10" font-family="Inter, Arial, Helvetica, sans-serif" font-size="54" font-weight="650" letter-spacing="-1">Digibee</text>
            @endif
        </svg>
        @break

    @case('promob')
        @if ($variant === 'full')
            <svg viewBox="0 0 230 84" role="img" aria-label="Promob" {{ $attributes->merge(['class' => 'h-10 w-auto']) }}>
                <text x="2" y="52" fill="#3d4146" font-family="Inter, Arial, Helvetica, sans-serif" font-size="58" font-weight="700" font-style="italic" letter-spacing="-2">promob</text>
                <text x="70" y="76" fill="#3d4146" font-family="Inter, Arial, Helvetica, sans-serif" font-size="17" font-style="italic">software solutions</text>
            </svg>
        @else
            <svg viewBox="0 0 60 60" role="img" aria-label="Promob" {{ $attributes->merge(['class' => 'h-7 w-auto']) }}>
                <rect x="1" y="1" width="58" height="58" rx="14" fill="#3d4146" />
                <text x="13" y="45" fill="#fff" font-family="Inter, Arial, Helvetica, sans-serif" font-size="44" font-weight="700" font-style="italic">p</text>
            </svg>
        @endif
        @break

    @case('svl')
        @if ($variant === 'full')
            <svg viewBox="0 0 220 84" role="img" aria-label="SVL — Sistema de Vendas Leo" {{ $attributes->merge(['class' => 'h-10 w-auto']) }}>
                <rect x="0" y="6" width="96" height="60" rx="14" fill="#1B4D2E" />
                <text x="12" y="50" fill="#AADB1E" font-family="Inter, Arial, Helvetica, sans-serif" font-size="38" font-weight="800" letter-spacing="-1">SVL</text>
                <text x="106" y="34" fill="#1B4D2E" font-family="Inter, Arial, Helvetica, sans-serif" font-size="17" font-weight="600">Sistema de</text>
                <text x="106" y="56" fill="#1B4D2E" font-family="Inter, Arial, Helvetica, sans-serif" font-size="17" font-weight="600">Vendas Leo</text>
            </svg>
        @else
            <svg viewBox="0 0 84 60" role="img" aria-label="SVL" {{ $attributes->merge(['class' => 'h-7 w-auto']) }}>
                <rect x="1" y="1" width="82" height="58" rx="14" fill="#1B4D2E" />
                <text x="9" y="42" fill="#AADB1E" font-family="Inter, Arial, Helvetica, sans-serif" font-size="32" font-weight="800" letter-spacing="-1">SVL</text>
            </svg>
        @endif
        @break

    @case('erp')
        @if ($variant === 'full')
            <svg viewBox="0 0 220 84" role="img" aria-label="ERP — SAP ou Viasoft" {{ $attributes->merge(['class' => 'h-10 w-auto']) }}>
                <rect x="1" y="7" width="94" height="58" rx="14" fill="none" stroke="#3d4146" stroke-width="4" />
                <text x="12" y="50" fill="#3d4146" font-family="Inter, Arial, Helvetica, sans-serif" font-size="36" font-weight="800" letter-spacing="-1">ERP</text>
                <text x="106" y="34" fill="#3d4146" font-family="Inter, Arial, Helvetica, sans-serif" font-size="17" font-weight="600">SAP S/4HANA</text>
                <text x="106" y="56" fill="#3d4146" font-family="Inter, Arial, Helvetica, sans-serif" font-size="17" font-weight="600">ou Viasoft</text>
            </svg>
        @else
            <svg viewBox="0 0 84 60" role="img" aria-label="ERP" {{ $attributes->merge(['class' => 'h-7 w-auto']) }}>
                <rect x="2" y="2" width="80" height="56" rx="14" fill="#fff" stroke="#3d4146" stroke-width="4" />
                <text x="10" y="42" fill="#3d4146" font-family="Inter, Arial, Helvetica, sans-serif" font-size="30" font-weight="800" letter-spacing="-1">ERP</text>
            </svg>
        @endif
        @break

    @case('viasoft')
        @if ($variant === 'full')
            <svg viewBox="0 0 220 84" role="img" aria-label="Viasoft Construshow" {{ $attributes->merge(['class' => 'h-10 w-auto']) }}>
                <text x="2" y="48" fill="#e5731c" font-family="Inter, Arial, Helvetica, sans-serif" font-size="46" font-weight="800" letter-spacing="-1.5">viasoft</text>
                <text x="4" y="74" fill="#3d4146" font-family="Inter, Arial, Helvetica, sans-serif" font-size="19" font-weight="600">Construshow</text>
            </svg>
        @else
            <svg viewBox="0 0 60 60" role="img" aria-label="Viasoft" {{ $attributes->merge(['class' => 'h-7 w-auto']) }}>
                <rect x="1" y="1" width="58" height="58" rx="14" fill="#e5731c" />
                <text x="14" y="44" fill="#fff" font-family="Inter, Arial, Helvetica, sans-serif" font-size="40" font-weight="800">V</text>
            </svg>
        @endif
        @break

    @case('vtex')
        @if ($variant === 'full')
            <svg viewBox="0 0 220 84" role="img" aria-label="VTEX — loja virtual" {{ $attributes->merge(['class' => 'h-10 w-auto']) }}>
                <text x="2" y="54" fill="#f71963" font-family="Inter, Arial, Helvetica, sans-serif" font-size="56" font-weight="800" letter-spacing="-2">VTEX</text>
                <text x="4" y="78" fill="#3d4146" font-family="Inter, Arial, Helvetica, sans-serif" font-size="17" font-weight="600">loja virtual</text>
            </svg>
        @else
            <svg viewBox="0 0 60 60" role="img" aria-label="VTEX" {{ $attributes->merge(['class' => 'h-7 w-auto']) }}>
                <rect x="1" y="1" width="58" height="58" rx="14" fill="#f71963" />
                <text x="15" y="44" fill="#fff" font-family="Inter, Arial, Helvetica, sans-serif" font-size="40" font-weight="800">V</text>
            </svg>
        @endif
        @break

    @case('bigquery')
        @if ($variant === 'full')
            <svg viewBox="0 0 260 84" role="img" aria-label="Google BigQuery" {{ $attributes->merge(['class' => 'h-10 w-auto']) }}>
                <text x="2" y="54" fill="#4285f4" font-family="Inter, Arial, Helvetica, sans-serif" font-size="46" font-weight="700" letter-spacing="-1.5">BigQuery</text>
            </svg>
        @else
            <svg viewBox="0 0 60 60" role="img" aria-label="BigQuery" {{ $attributes->merge(['class' => 'h-7 w-auto']) }}>
                <rect x="1" y="1" width="58" height="58" rx="14" fill="#4285f4" />
                <text x="12" y="43" fill="#fff" font-family="Inter, Arial, Helvetica, sans-serif" font-size="34" font-weight="800">BQ</text>
            </svg>
        @endif
        @break
@endswitch
