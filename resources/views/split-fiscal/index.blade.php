{{-- A "Monitoramento Digibee" board for Leo staff (any account, via Entra):
     Split Fiscal or SVL ⇄ ERP, as `$board->digibeeBoard` says. Split Fiscal's
     magic link (public/split-fiscal) renders the same pieces in its own shell. --}}
@php
    $digibeeBoard = $board->digibeeBoard;
@endphp
<x-layouts.layout :title="$digibeeBoard->title()">
    {{-- `!overflow-visible`: the "Compartilhar" popover hangs below the panel. --}}
    <x-ui.hero-panel compact class="mb-6 !overflow-visible">
        <x-ui.page-header eyebrow="Monitoramento Digibee" :title="$digibeeBoard->title()"
            :description="$digibeeBoard->config('description')">
            @if ($digibeeBoard->shareable())
                @can('share', \App\Models\SplitFiscalExecution::class)
                    <x-slot:actions>
                        <div class="relative">
                            <x-forms.button type="button" variant="glass" class="!h-9 !text-sm"
                                data-ak-toggle="split-fiscal-share-dropdown" data-ak-toggle-classes="hidden" data-ak-toggle-blur="true">
                                <x-heroicon-o-share class="size-4" /> Compartilhar
                            </x-forms.button>
                            <div id="split-fiscal-share-dropdown" class="absolute right-0 top-full z-40 mt-1.5 hidden w-80 rounded-field border border-line bg-surface p-4 shadow-xl">
                                <x-split-fiscal.share-panel />
                            </div>
                        </div>
                    </x-slot:actions>
                @endcan
            @endif
        </x-ui.page-header>
    </x-ui.hero-panel>

    <div class="space-y-6">
        <x-split-fiscal.board :board="$board" :urls="$urls" />
        <x-split-fiscal.filters :board="$board" :urls="$urls" />
        <x-split-fiscal.feed :board="$board" :urls="$urls" />
        <x-split-fiscal.processes :board="$board" />
    </div>

    <x-split-fiscal.payload-dialog />
</x-layouts.layout>
