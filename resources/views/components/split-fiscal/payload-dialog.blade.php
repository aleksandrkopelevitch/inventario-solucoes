{{-- The dialog "Ver envio e resposta" opens (modal.js, data-ak-modal-open).
     The board's own rather than the layout's #main-modal: the magic link's
     shell has no #main-modal, and one dialog serves both surfaces. Outside the
     swapped slots, so a poll landing while it is open does not close it. --}}
<dialog id="split-fiscal-modal" {{ $attributes->merge(['class' => 'fixed inset-0 m-auto w-full max-w-5xl rounded-card border border-line p-0 shadow-2xl backdrop:bg-black/50']) }}>
    <div data-loading class="flex items-center justify-center p-12">
        <div class="flex gap-1.5">
            <span class="size-2 animate-bounce rounded-full bg-line-2" style="animation-delay:0s"></span>
            <span class="size-2 animate-bounce rounded-full bg-line-2" style="animation-delay:.15s"></span>
            <span class="size-2 animate-bounce rounded-full bg-line-2" style="animation-delay:.3s"></span>
        </div>
    </div>
    <div data-content></div>
</dialog>
