{{-- A GROUP on the desktop rail (layout.blade.php's `$sections`, an item with
     `children`): one icon whose hover flyout is a small menu — the group's
     name over its children's links ("Monitoramento Digibee" → Split Fiscal,
     SVL ⇄ ERP).

     The icon itself links to the first child, so a click, a tap or Enter goes
     somewhere useful; the menu opens on hover and on keyboard focus
     (`group-focus-within`). Unlike a plain item's label, the flyout takes the
     pointer: it is `invisible` (which also refuses clicks) until shown, and it
     starts at the rail's edge, flush with the icon, so the pointer crosses no
     gap on its way in. `fixed`, its `top` set by rail-scroll.js from this
     wrapper (`data-ak-rail-link`), like every flyout on a rail that scrolls. --}}
@props(['item'])
@php
    $children = array_values(array_filter($item['children'], fn (array $child) => \Illuminate\Support\Facades\Route::has($child['route'])));
    $on = $children !== [] && request()->routeIs(...(array) $item['active']);
@endphp

@if ($children !== [])
    <div data-ak-rail-link {{ $attributes->merge(['class' => 'group relative w-full']) }}>
        <a href="{{ route($children[0]['route']) }}" aria-haspopup="true" aria-label="{{ $item['label'] }}"
           @class([
               'relative flex h-10 w-full items-center justify-center rounded-field transition-colors',
               'text-sidebar-ink hover:bg-white/[0.06]' => ! $on,
               'bg-lime/15' => $on,
           ])>
            @if ($on)
                <span class="absolute -left-3 inset-y-2 w-[3px] rounded-r bg-lime shadow-[0_0_10px_1px_rgba(170,219,30,0.55)]"></span>
            @endif
            <x-dynamic-component :component="'heroicon-o-'.$item['icon']" @class(['size-5 transition-colors', 'text-lime' => $on, 'text-sidebar-faint group-hover:text-white' => ! $on]) />
        </a>

        <div data-ak-rail-flyout
             class="invisible fixed left-[60px] z-50 min-w-56 translate-x-1 overflow-hidden rounded-r-field rounded-bl-field bg-sidebar pb-1.5 opacity-0 shadow-[8px_0_20px_-6px_rgba(0,0,0,0.35)] transition-[opacity,transform,visibility] duration-150 group-hover:visible group-hover:translate-x-0 group-hover:opacity-100 group-focus-within:visible group-focus-within:translate-x-0 group-focus-within:opacity-100">
            <p class="flex h-10 items-center whitespace-nowrap pl-3 pr-4 text-sm font-medium text-white">{{ $item['label'] }}</p>
            <nav class="flex flex-col border-t border-white/10 px-1.5 pt-1.5" aria-label="{{ $item['label'] }}">
                @foreach ($children as $child)
                    @php
                        $childOn = request()->routeIs(...(array) $child['active']);
                    @endphp
                    <a href="{{ route($child['route']) }}" @if ($childOn) aria-current="page" @endif
                       @class([
                           'flex items-center gap-2.5 whitespace-nowrap rounded-field px-2.5 py-2 text-sm no-underline transition-colors',
                           'text-sidebar-ink hover:bg-white/[0.08] hover:text-white' => ! $childOn,
                           'bg-lime/15 text-white' => $childOn,
                       ])>
                        @isset($child['icon'])
                            <x-dynamic-component :component="'heroicon-o-'.$child['icon']" @class(['size-4 shrink-0', 'text-lime' => $childOn, 'text-sidebar-faint' => ! $childOn]) />
                        @endisset
                        {{ $child['label'] }}
                    </a>
                @endforeach
            </nav>
        </div>
    </div>
@endif
