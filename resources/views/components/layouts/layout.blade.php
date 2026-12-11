<!DOCTYPE html>
<html lang="pt-BR" class="overflow-x-clip">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? config('app.name') }}</title>
    {{-- Inter's latin file, preloaded: it is what nearly every glyph on the
         page is set in, and without this the browser only discovers it after
         parsing the whole stylesheet. Just the regular face — the italic and
         the non-latin "rest" files are fetched only when such text is on screen
         (unicode-range in app.css). Space Mono is self-hosted too since
         2026-11-12; the Google Fonts stylesheet it came from was a
         render-blocking request to a third party on every page. --}}
    <link rel="preload" as="font" type="font/woff2" crossorigin href="{{ Vite::asset('resources/fonts/InterVariable-latin.woff2') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen overflow-x-clip bg-surface text-body font-sans text-[14.5px] antialiased">

@php
    $sections = [
        'Catálogo' => [
            ['route' => 'profile.show', 'label' => 'Visão geral', 'icon' => 'home', 'active' => 'profile.show'],
            ['route' => 'solutions.index', 'label' => 'Soluções', 'icon' => 'squares-2x2', 'active' => ['solutions.index', 'solutions.show', 'solutions.spreadsheet'], 'can' => 'viewAny', 'canModel' => \App\Models\Solution::class],
            ['route' => 'people.index', 'label' => 'Pessoas', 'icon' => 'users', 'active' => 'people.*', 'can' => 'viewAny', 'canModel' => \App\Models\Person::class],
            ['route' => 'companies.index', 'label' => 'Empresas', 'icon' => 'building-office-2', 'active' => 'companies.*', 'can' => 'viewAny', 'canModel' => \App\Models\Company::class],
        ],
        'Governança' => [
            // `/docs` itself gets no entry: it is its own shell with its own top
            // bar, reached from the cadernos catalog (which is also where an
            // admin decides what it shows) and from the switcher inside it.
            ['route' => 'notebooks.index', 'label' => 'Cadernos', 'icon' => 'book-open', 'active' => 'notebooks.*', 'can' => 'viewAny'],
            ['route' => 'watch.index', 'label' => 'Acompanhamento', 'icon' => 'clipboard-document-check', 'active' => 'watch.*', 'can' => 'viewAny', 'canModel' => \App\Models\WatchItem::class],
            ['route' => 'documentation.index', 'label' => 'Cobertura da documentação', 'icon' => 'chart-bar-square', 'active' => 'documentation.*', 'can' => 'viewAny'],
            ['route' => 'solutions.map', 'label' => 'Mapa do ecossistema', 'icon' => 'globe-alt', 'active' => 'solutions.map'],
            // A GROUP: one rail icon whose hover flyout lists its `children`
            // (each a plain item, `can` included). The boards are open to every
            // account, like the map: they belong to no module.
            ['label' => 'Monitoramento Digibee', 'icon' => 'signal', 'children' => [
                ['route' => 'split-fiscal.index', 'label' => 'Split Fiscal', 'icon' => 'arrows-right-left', 'active' => 'split-fiscal.*'],
                ['route' => 'svl-erp.index', 'label' => 'SVL ⇄ ERP', 'icon' => 'shopping-cart', 'active' => 'svl-erp.*'],
                ['route' => 'vtex.index', 'label' => 'E-Commerce / VTEX', 'icon' => 'shopping-bag', 'active' => 'vtex.*'],
            ]],
            // Two entries, because they are two audiences. Connecting a chat
            // client is ungated — any account does it for itself
            // (App\Mcp\Actor). Minting a TOKEN is
            // still admin-only (`McpTokenPolicy`), because a token is not an
            // account: it reads the whole catalog and belongs to whatever
            // program holds it.
            ['route' => 'mcp.connect', 'label' => 'Conexão MCP', 'icon' => 'bolt', 'active' => 'mcp.connect'],
            ['route' => 'mcp-tokens.index', 'label' => 'Tokens MCP', 'icon' => 'key', 'active' => 'mcp-tokens.*', 'can' => 'viewAny', 'canModel' => \App\Models\McpToken::class],
            ['route' => 'mcp-writes.index', 'label' => 'Alterações via MCP', 'icon' => 'clock', 'active' => 'mcp-writes.*', 'can' => 'viewAny', 'canModel' => \App\Models\McpWrite::class],
            // The server's Digibee session — a credential, so admin-only like the
            // tokens above (`DigibeeMonitorSessionPolicy`).
            ['route' => 'digibee-session.index', 'label' => 'Sessão Digibee', 'icon' => 'arrow-right-end-on-rectangle', 'active' => 'digibee-session.*', 'can' => 'viewAny', 'canModel' => \App\Models\DigibeeMonitorSession::class],
            // The design-system catalogue, for whoever builds screens: offered
            // to admins only (`UserPolicy::manage` is the app's admin-only
            // ability). The page itself stays open to any account.
            ['route' => 'showcase', 'label' => 'Componentes', 'icon' => 'swatch', 'active' => 'showcase', 'can' => 'manage', 'canModel' => \App\Models\User::class],
        ],
    ];

    // The `can` gate, applied ONCE, here — not in each loop that draws the rail.
    // It used to live in both (the desktop rail and the mobile drawer) as two
    // copies of the same three lines, each hard-coding `Notebook` as the model
    // to ask about. That was invisible while the knowledge-base settings were
    // the only gated entry, because `NotebookPolicy::viewAny` says yes to every
    // Viewer: a second entry with a policy of its own was offered to everybody
    // in the drawer while being correctly hidden in the rail.
    //
    // `canModel` is how an item names the model its ability belongs to; the
    // default stays `Notebook` for the entry that was already here. Every
    // module's entries carry their `viewAny`, so a module whose level is None
    // (App\Enums\AccessLevel) is simply absent from the rail.
    $allowed = fn (array $item) => ! isset($item['can'])
        || (auth()->user()?->can($item['can'], $item['canModel'] ?? \App\Models\Notebook::class) ?? false);

    // A group keeps the children an account may open, and goes when none is
    // left; it lights up when one of them does.
    $sections = array_map(fn (array $items) => array_values(array_filter(array_map(function (array $item) use ($allowed) {
        if (! isset($item['children'])) {
            return $allowed($item) ? $item : null;
        }

        $item['children'] = array_values(array_filter($item['children'], $allowed));

        return $item['children'] === [] ? null : $item + [
            'active' => array_merge(...array_map(fn (array $child) => (array) $child['active'], $item['children'])),
        ];
    }, $items))), $sections);

    // A section whose every item was gated away would still draw its divider
    // (desktop) and its heading (mobile) — a label over nothing.
    $sections = array_filter($sections);
@endphp

<div class="grid min-h-screen md:grid-cols-[72px_1fr]">

    {{-- Sidebar — icon-only rail; each item projects its label as a flyout on
         hover (see the hover flyout <span> below).

         Three parts: the logo pinned at the top, the user's menu pinned at the
         bottom, and the items between them in a region that scrolls on its own
         when the screen is too short to hold them all (`data-ak-rail-scroll`,
         rail-scroll.js). The native scrollbar is hidden — a 72px rail has no
         room for one — and two arrows take its place, each shown only while
         there is something to scroll to in its direction: hovering scrolls
         continuously, a click (or Enter) moves one step. --}}
    <aside data-ak-rail class="sticky top-0 z-40 flex h-screen flex-col items-center bg-sidebar bg-linear-to-b from-sidebar-top to-sidebar-bottom px-3 py-4 text-sidebar-ink max-md:hidden">
        <a href="{{ route('profile.show') }}" class="mb-2.5 flex size-10 shrink-0 items-center justify-center no-underline" title="iSol — Inventário de Soluções">
            <img src="{{ Vite::asset('resources/img/logo-isol-icone.png') }}" alt="iSol" class="size-9 rounded-field">
        </a>

        <div class="relative flex min-h-0 w-full flex-1 flex-col">
        <x-forms.button type="button" variant="ghost" data-ak-rail-arrow="up" hidden aria-label="Rolar o menu para cima"
            class="!absolute inset-x-0 top-0 z-10 !h-7 !rounded-field !p-0 !text-sidebar-faint bg-linear-to-b from-sidebar-top via-sidebar-top/90 to-transparent hover:!text-white">
            <x-heroicon-o-chevron-up class="size-4" />
        </x-forms.button>

        <div data-ak-rail-scroll class="flex min-h-0 w-full flex-1 flex-col items-center gap-1 overflow-y-auto overscroll-contain [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
        @foreach ($sections as $sectionLabel => $items)
            @unless ($loop->first)
                <div class="my-1 h-px w-7 bg-white/10"></div>
            @endunless
            <nav class="flex w-full flex-col items-center gap-1" aria-label="{{ $sectionLabel }}">
                @foreach ($items as $item)
                    @if (isset($item['children']))
                        <x-layouts.rail-group :item="$item" />
                        @continue
                    @endif
                    @php
                        $has = \Illuminate\Support\Facades\Route::has($item['route']);
                        $on = $has && request()->routeIs(...(array) $item['active']);
                        // An item may declare an ability it needs (`can`), checked
                        // against Notebook — the only gated entry today is the
                        // knowledge-base settings screen, which is admin-only. The
                        // rail hides what an account cannot open rather than
                        // offering a link that answers 403.
                    @endphp
                    <a href="{{ $has ? route($item['route']) : '#' }}" data-ak-rail-link
                       @class([
                           'group relative flex h-10 w-full items-center justify-center rounded-field transition-colors',
                           'text-sidebar-ink hover:bg-white/[0.06]' => ! $on,
                           'bg-lime/15' => $on,
                           'pointer-events-none opacity-40' => ! $has,
                       ])>
                        @if ($on)
                            {{-- Active indicator: the lime bar now carries a soft lime glow
                                 (the brand's one vivid color, finally in a lead role). --}}
                            <span class="absolute -left-3 inset-y-2 w-[3px] rounded-r bg-lime shadow-[0_0_10px_1px_rgba(170,219,30,0.55)]"></span>
                        @endif
                        <x-dynamic-component :component="'heroicon-o-'.$item['icon']" @class(['size-5 transition-colors', 'text-lime' => $on, 'text-sidebar-faint group-hover:text-white' => ! $on]) />

                        {{-- Hover flyout: label projects out to the right of the
                             icon, continuing the sidebar green, rounded on the
                             outer (right) corners. Purely visual (pointer-events-none).
                             `fixed`, with its `top` set on hover by
                             rail-scroll.js: inside the scrolling region an
                             absolute flyout would be clipped by it. --}}
                        <span data-ak-rail-flyout class="pointer-events-none fixed left-[60px] z-50 flex h-10 translate-x-1 items-center whitespace-nowrap rounded-r-field bg-sidebar pl-3 pr-4 text-sm font-medium text-white opacity-0 shadow-[8px_0_20px_-6px_rgba(0,0,0,0.35)] transition-[opacity,transform] duration-150 group-hover:translate-x-0 group-hover:opacity-100">
                            {{ $item['label'] }}
                        </span>
                    </a>
                @endforeach
            </nav>
        @endforeach
        </div>

        <x-forms.button type="button" variant="ghost" data-ak-rail-arrow="down" hidden aria-label="Rolar o menu para baixo"
            class="!absolute inset-x-0 bottom-0 z-10 !h-7 !rounded-field !p-0 !text-sidebar-faint bg-linear-to-t from-sidebar-bottom via-sidebar-bottom/90 to-transparent hover:!text-white">
            <x-heroicon-o-chevron-down class="size-4" />
        </x-forms.button>
        </div>

        {{-- Pinned to the bottom, outside the scrolling region. --}}
        <div class="shrink-0 pt-1.5">
            <x-layouts.user-menu />
        </div>
    </aside>

    {{-- Main --}}
    {{-- `fluid` (opt-in per page, e.g. the caderno editor) pins the column to the
         viewport height so the page can build its own internal scroll + footer
         (composer) instead of the default document-scroll canvas. --}}
    <div @class(['relative flex min-w-0 flex-col', 'h-screen overflow-hidden' => ($fluid ?? false)])>
        {{-- `fluid` pages (the caderno editor, the map, the spreadsheet) run edge-to-edge without the
             breadcrumb header — they own their whole viewport height. --}}
        @unless ($fluid ?? false)
            {{-- Ambient corner glow — the model's `.glow-corner`, anchored to
                 this FULL-WIDTH column (not `<main>`, which is capped at
                 max-w-[1080px] and centered) so it always bleeds from the
                 page's actual top-right corner, even on wide viewports where
                 `<main>` is narrower than the page (see
                 [[radiant-protocol-redesign]]/[[documentation-model-artifact]]).
                 `html`/`body{overflow-x-clip}` clip the negative `-right`
                 offset instead of `overflow-hidden` here (would break the
                 sticky header below, same ancestor) — `clip` unlike `hidden`
                 doesn't turn the root into a scroll container, so
                 `position: sticky` still resolves against the real viewport
                 (verified: `overflow-x-hidden` on html/body silently breaks
                 every sticky header in the app). `-z-10` works because this
                 `relative` parent is not a stacking context. --}}
            <div class="pointer-events-none absolute -top-[220px] -right-[160px] -z-10 h-[520px] w-[640px] rounded-full opacity-50 blur-[70px]"
                 style="background: conic-gradient(from 140deg, var(--color-glow-a), var(--color-glow-b), var(--color-glow-c), var(--color-glow-a))"></div>
        <header class="sticky top-0 z-30 flex h-14 items-center justify-between gap-4 border-b border-line/60 bg-surface/70 px-5 shadow-sm backdrop-blur-md md:px-8">
            <div class="flex min-w-0 items-center gap-2 text-[13.5px] text-faint">
                <x-forms.button type="button" variant="ghost" data-ak-mobile-nav-open aria-label="Abrir menu"
                    class="md:hidden !size-9 !justify-center !rounded-field !p-0 !text-muted hover:!bg-raised hover:!text-ink">
                    <x-heroicon-o-bars-3 class="size-5" />
                </x-forms.button>
                <a href="{{ route('profile.show') }}" class="text-muted no-underline hover:text-ink">Inventário</a>
                @forelse ($breadcrumbs ?? [] as $crumb)
                    <x-heroicon-o-chevron-right class="size-4 shrink-0" />
                    @if ($crumb['url'] ?? null)
                        <a href="{{ $crumb['url'] }}" @class([
                            'truncate no-underline hover:text-ink',
                            'font-semibold text-ink hover:underline' => $loop->last,
                            'text-muted' => ! $loop->last,
                        ])>{{ $crumb['label'] }}</a>
                    @else
                        <b class="truncate font-semibold text-ink">{{ $crumb['label'] }}</b>
                    @endif
                @empty
                    <x-heroicon-o-chevron-right class="size-4 shrink-0" />
                    <b class="truncate font-semibold text-ink">{{ $title ?? 'Visão geral' }}</b>
                @endforelse
            </div>
            <div class="flex items-center gap-2">
                {{ $actions ?? '' }}
            </div>
        </header>
        @endunless

        <main @class([
            'mx-auto w-full max-w-[1080px] px-5 pb-24 pt-7 md:px-8 has-data-[ak-watch-view=kanban]:max-w-[1640px]' => ! ($fluid ?? false),
            'flex min-h-0 flex-1 flex-col' => ($fluid ?? false),
        ])>
            {{ $slot }}
        </main>
    </div>
</div>

<x-layouts.alert-modal />

{{-- Main Modal — content loaded via AJAX (Modal.loadFromURLAndOpen) --}}
<dialog id="main-modal" class="fixed inset-0 m-auto w-full max-w-2xl rounded-card border border-line p-0 shadow-2xl backdrop:bg-black/50">
    <div data-loading class="flex items-center justify-center p-12">
        <div class="flex gap-1.5">
            <span class="size-2 animate-bounce rounded-full bg-line-2" style="animation-delay:0s"></span>
            <span class="size-2 animate-bounce rounded-full bg-line-2" style="animation-delay:.15s"></span>
            <span class="size-2 animate-bounce rounded-full bg-line-2" style="animation-delay:.3s"></span>
        </div>
    </div>
    <div data-content></div>
</dialog>

<x-layouts.toast />

{{-- Side Panel — generic shell, content loaded via AJAX --}}
<div id="side-panel-overlay"
     class="pointer-events-none fixed inset-0 z-40 bg-black/30 opacity-0 transition-opacity duration-300"
     data-ak-panel-close></div>

<aside id="side-panel"
       class="fixed right-0 top-0 z-50 flex h-full w-96 max-w-full translate-x-full flex-col bg-surface text-body shadow-2xl transition-transform duration-300">
    <div data-panel-placeholder class="flex flex-1 items-center justify-center">
        <div class="flex gap-1.5">
            <span class="size-2 animate-bounce rounded-full bg-line-2" style="animation-delay:0s"></span>
            <span class="size-2 animate-bounce rounded-full bg-line-2" style="animation-delay:.15s"></span>
            <span class="size-2 animate-bounce rounded-full bg-line-2" style="animation-delay:.3s"></span>
        </div>
    </div>
</aside>

{{-- Mobile navigation drawer — the section nav (desktop icon rail is hidden
     below md) as a left slide-in panel with expanded icons + labels. Opened
     by any [data-ak-mobile-nav-open] trigger; closed by the overlay, the
     close button, each nav link, or Esc (see mobile-nav.js). --}}
<div id="mobile-nav-overlay"
     class="pointer-events-none fixed inset-0 z-[60] bg-black/40 opacity-0 transition-opacity duration-300 md:hidden"
     data-ak-mobile-nav-close></div>

<aside id="mobile-nav" aria-hidden="true"
       class="fixed left-0 top-0 z-[70] flex h-full w-72 max-w-[82%] -translate-x-full flex-col bg-sidebar bg-linear-to-b from-sidebar-top to-sidebar-bottom text-sidebar-ink shadow-2xl transition-transform duration-300 md:hidden">
    <div class="flex items-center justify-between px-4 py-4">
        <a href="{{ route('profile.show') }}" class="flex items-center gap-2 no-underline">
            <img src="{{ Vite::asset('resources/img/logo-isol-icone.png') }}" alt="iSol" class="size-9 rounded-field">
            <span class="font-display text-sm font-semibold text-white">Inventário</span>
        </a>
        <x-forms.button type="button" variant="ghost" data-ak-mobile-nav-close aria-label="Fechar menu"
            class="!size-9 !justify-center !rounded-field !p-0 !text-sidebar-faint hover:!bg-white/[0.06] hover:!text-white">
            <x-heroicon-o-x-mark class="size-5" />
        </x-forms.button>
    </div>

    <nav class="flex-1 overflow-y-auto px-3 pb-4">
        @foreach ($sections as $sectionLabel => $items)
            <p class="px-3 pb-1.5 pt-4 text-[11px] font-semibold uppercase tracking-wide text-sidebar-faint">{{ $sectionLabel }}</p>
            @foreach ($items as $item)
                @if (isset($item['children']))
                    {{-- A group: its label, then its children indented under it. --}}
                    <p class="flex items-center gap-3 px-3 pb-1 pt-2.5 text-sm font-medium text-sidebar-ink">
                        <x-dynamic-component :component="'heroicon-o-'.$item['icon']" class="size-5 shrink-0 text-sidebar-faint" />
                        {{ $item['label'] }}
                    </p>
                    @foreach ($item['children'] as $child)
                        @php
                            $childOn = request()->routeIs(...(array) $child['active']);
                        @endphp
                        <a href="{{ route($child['route']) }}" data-ak-mobile-nav-close
                           @class([
                               'relative ml-8 flex items-center rounded-field px-3 py-2 text-sm no-underline transition-colors',
                               'text-sidebar-ink hover:bg-white/[0.06] hover:text-white' => ! $childOn,
                               'bg-lime/15 text-white' => $childOn,
                           ])>
                            @if ($childOn)
                                <span class="absolute left-0 inset-y-2 w-[3px] rounded-r bg-lime"></span>
                            @endif
                            {{ $child['label'] }}
                        </a>
                    @endforeach
                    @continue
                @endif
                @php
                    $has = \Illuminate\Support\Facades\Route::has($item['route']);
                    $on = $has && request()->routeIs(...(array) $item['active']);
                @endphp
                <a href="{{ $has ? route($item['route']) : '#' }}"
                   data-ak-mobile-nav-close
                   @class([
                       'group relative flex items-center gap-3 rounded-field px-3 py-2.5 text-sm font-medium no-underline transition-colors',
                       'text-sidebar-ink hover:bg-white/[0.06] hover:text-white' => ! $on,
                       'bg-lime/15 text-white' => $on,
                       'pointer-events-none opacity-40' => ! $has,
                   ])>
                    @if ($on)
                        <span class="absolute left-0 inset-y-2 w-[3px] rounded-r bg-lime shadow-[0_0_10px_1px_rgba(170,219,30,0.55)]"></span>
                    @endif
                    <x-dynamic-component :component="'heroicon-o-'.$item['icon']" @class(['size-5 shrink-0 transition-colors', 'text-lime' => $on, 'text-sidebar-faint group-hover:text-white' => ! $on]) />
                    {{ $item['label'] }}
                </a>
            @endforeach
        @endforeach
    </nav>

    <div class="flex items-center gap-3 border-t border-white/10 px-4 py-3">
        <x-ui.avatar :name="auth()->user()->name" :src="auth()->user()->avatarUrl()" size="md" />
        <div class="min-w-0 flex-1">
            <p class="truncate text-sm font-medium text-white">{{ auth()->user()->name }}</p>
        </div>
        <a href="#" data-ak-modal-open="main-modal" data-ak-modal-url="{{ route('profile.edit') }}"
           data-ak-mobile-nav-close aria-label="Editar perfil"
           class="flex size-9 shrink-0 items-center justify-center rounded-field text-sidebar-faint no-underline hover:bg-white/[0.06] hover:text-white">
            <x-heroicon-o-user-circle class="size-5" />
        </a>
    </div>
</aside>


</body>
</html>
