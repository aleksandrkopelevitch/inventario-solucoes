{{-- The Split Fiscal dashboard's magic link: the same x-ui.public-link the
     spreadsheet and a caderno use. --}}
<div id="{{ $domId }}">
    <h3 class="font-display text-base font-semibold text-ink">Compartilhar painel</h3>

    <x-ui.public-link class="mt-3"
        :public-url="$publicUrl"
        :share-url="route('split-fiscal.share')"
        :unshare-url="route('split-fiscal.unshare')"
        form-id="split-fiscal-public-link"
        field-label="Link público do painel"
        shared="Qualquer pessoa com este link vê o painel do Split Fiscal sem login — inclusive os payloads (com dados pessoais e credenciais mascarados) e o botão “Atualizar agora”."
        unshared="Gere um link público para quem é de fora da Leo (ex.: o time da Cyncly, do Promob ERP) acompanhar o Split Fiscal sem login." />
</div>
