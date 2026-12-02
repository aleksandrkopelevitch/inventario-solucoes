{{-- The Split Fiscal dashboard for Leo staff (any account, via Entra). The
     magic link (public/split-fiscal) renders the same three pieces in its own
     shell. --}}
<x-layouts.layout title="Split Fiscal">
    {{-- `!overflow-visible`: the "Compartilhar" popover hangs below the panel. --}}
    <x-ui.hero-panel compact class="mb-6 !overflow-visible">
        <x-ui.page-header eyebrow="Integrações" title="Split Fiscal"
            description="Acompanhe, quase em tempo real, as notas e títulos trocados entre o SAP e o Promob ERP pela Digibee: o que foi enviado, o que voltou e o que deu erro.">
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
