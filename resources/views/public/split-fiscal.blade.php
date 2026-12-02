{{-- The Split Fiscal dashboard on its magic link — the same board, filters and
     feed as the internal screen (split-fiscal/index), in the public shell: no
     sidebar, no account corner, no "Compartilhar". --}}
<x-layouts.public-sheet title="Split Fiscal">
    <div class="min-h-0 flex-1 overflow-y-auto">
        <div class="mx-auto max-w-[1400px] space-y-6 px-4 py-6 sm:px-6">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-muted">Leo Madeiras · Integrações</p>
                <h1 class="mt-1 font-display text-2xl font-bold tracking-tight text-ink">Split Fiscal</h1>
                <p class="mt-1 max-w-3xl text-sm text-muted">
                    Notas e títulos trocados entre o SAP e o Promob ERP pela Digibee: o que foi enviado, o que voltou e o que deu erro.
                </p>
            </div>

            <x-split-fiscal.board :board="$board" :urls="$urls" />
            <x-split-fiscal.filters :board="$board" :urls="$urls" />
            <x-split-fiscal.feed :board="$board" :urls="$urls" />
            <x-split-fiscal.processes :board="$board" />
        </div>
    </div>

    <x-split-fiscal.payload-dialog />
</x-layouts.public-sheet>
