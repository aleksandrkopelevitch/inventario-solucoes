{{-- The three systems of the Split Fiscal dashboard, redrawn as inline SVG
     from the marks the user supplied (2026-12-02) — simplified, so they stay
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
@endswitch
