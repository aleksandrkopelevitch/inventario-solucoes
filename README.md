# Inventário de Soluções

Aplicação Laravel standalone para catalogar as soluções e integrações da Leo
Madeiras: cadastro de soluções/pessoas/empresas, os **relacionamentos** entre
as soluções (quem chama quem, lidos dos diagramas UML da documentação ou
cadastrados à mão) com um mapa read-only do ecossistema derivado deles,
documentação rica (estilo GitBook) em
árvore de páginas — com um assistente de IA que gera rascunhos (diagramas UML
incluídos), com **cenas
animadas** montadas a partir do texto (fluxo em etapas, antes → depois, árvore,
comparação lado a lado, linha do tempo), com **diagramas UML** escritos na própria
página (sequência, classes, componentes, implantação, casos de uso, atividades,
estados e pacotes, desenhados pelo app na notação UML, com tela cheia, o logo
das soluções do catálogo e um "Gerar com IA" que monta ou altera o diagrama a
partir da página) e com
valores sensíveis atrás de cadeado —, uma **base de conhecimento** interna (`/docs`) com os cadernos
publicados, um hub que reúne a cobertura dessa documentação,
um Especialista em Integrações que gera flowSpec Digibee em formato de chat — e
que sabe **escrever** esse documento num pipeline, implantá-lo em `test`,
testá-lo e corrigi-lo em rodadas —, a busca nos **logs de produção da
Digibee** (`/digibee-logs`, também pelo MCP) e o módulo do **Comitê de Arquitetura**,
onde uma proposta é preparada, entrevistada, vira deck e volta para o catálogo
depois de deliberada.

Quem fala com quem é a **documentação** que diz: um participante ou elemento de
um bloco `{% uml %}` vinculado a uma solução do catálogo (`"solution": "<slug>"`)
vira um relacionamento, com o sentido da chamada e a página onde está
documentado. Até 2026-11-27 isso vinha de um editor gráfico de topologia
(`/diagrams`); os 11 desenhos que existiam foram convertidos em blocos UML nos
cadernos correspondentes e o editor foi removido, junto com o canvas do AS IS /
TO BE do Comitê (hoje imagens enviadas). Detalhes em
`docs-and-specs/done/solution-relationships-from-uml.md`.

A documentação em si mora em **Cadernos** (`Notebook`, à la *Space* do GitBook),
e cada caderno se relaciona com **0..N soluções**: uma solução não tem páginas
próprias, ela é descrita pelos cadernos vinculados a ela. Antes disso o
contêiner era polimórfico (uma Solução **ou** um grupo avulso), o que obrigava
a documentação de uma integração a ser escrita duas vezes ou arquivada
arbitrariamente de um dos lados.

A base de infraestrutura genérica (form components, sistema de slots, módulos
JS, shells de layout, autenticação) foi portada do projeto de referência
**akop-pro**. O domínio legado daquele projeto (CRM Customer/Organization/
Interaction, análise DISC, extensão Chrome, multi-tenancy/RLS) **não** faz
parte deste projeto.

## Stack

- **Backend:** Laravel 13+, PHP 8.3+, SQLite ou PostgreSQL em dev (`.env.example` vem com SQLite), PostgreSQL em prod
- **Frontend:** Blade, Vanilla JS (sem jQuery), Tailwind CSS 4
- **Build:** Vite 8 (requer **Node 20+**)
- **Auth:** sessão web, sem self-registration (contas só por convite de admin); sessão de **12h ociosas** (`SESSION_LIFETIME=720`, janela deslizante — o `StartSession` reescreve o cookie a cada request)
- **Testes:** Pest 4 — sempre em SQLite `:memory:`, qualquer que seja o banco de dev (`phpunit.xml` define `DB_CONNECTION`/`DB_DATABASE`, e o Dotenv do Laravel não sobrescreve variável de ambiente já definida, então a suíte nunca toca o banco de verdade)

## Setup

```bash
composer install          # instala dependências PHP (inclui Pest)
cp .env.example .env       # configure APP/DB
php artisan key:generate
php artisan migrate
npm install && npm run build
```

## Comandos

```bash
composer dev          # serve + queue + pail + vite em paralelo
composer test         # Pest (php artisan test)
./vendor/bin/pint     # code style
npm run build && php artisan optimize
```

**Importar do GitBook.** Um *space* vira um caderno e cada página dele uma
`DocumentationPage`. É só-leitura contra o GitBook e re-executável: página já
trazida é atualizada, não duplicada.

```bash
php artisan gitbook:import --list                 # títulos dos spaces → ids
php artisan gitbook:import --space=<id>           # um space
php artisan gitbook:import --space=<id> --dry-run # não escreve nada
php artisan gitbook:import --all --dated          # snapshot do dia, por space
```

Um space é endereçado pelo id opaco, e `--list` é o único lugar que diz qual id
é qual título. `--notebook=` nomeia o caderno, `--flat` desiste do aninhamento
(a ancestralidade vira título) e `--dated` é o modo **snapshot**: o caderno se
chama `{Space}_imported_DD_MM_YYYY`, então cada dia é um caderno próprio e a
segunda execução do mesmo dia cai naquele mesmo — "sobrescrever se importado
hoje" é a regra de nome, não um segundo caminho de código.

`--dated` é também o **único modo que apaga**: página que o caderno tem e o
space não tem mais é removida, porque um caderno datado afirma ser aquele space
naquela data e uma página sobrando faz dele uma mentira. O que sai é **contado
e impresso**, e a importação comum nunca apaga nada — o caderno dela é um lugar
onde gente também escreve à mão, e uma página que alguém acrescentou ali não é
sobra. `--dated` recusa `--notebook=` (os dois nomeiam o caderno) e compõe com
`--all` (o nome é derivado por space).

> **Em produção, rode como `www-data` — nunca como root.**
>
> ```bash
> sudo -u www-data php artisan gitbook:import --space=<id>
> ```
>
> O import baixa as imagens e anexos do space e os re-hospeda como mídia da
> página. Em produção `MEDIA_DISK=local`, ou seja `storage/app/private`, que é
> um disco **privado** — o Flysystem cria pasta privada com `0700`. Rodado como
> root, cada pasta de mídia fica `drwx------ root:root`, e o php-fpm (que é
> `www-data`) não consegue nem entrar nela: o arquivo existe, a linha no banco
> existe, a importação relata sucesso, e todo `/files/{id}` responde permission
> denied. Pela aplicação o mesmo `0700` funciona, porque ali o dono já é o
> `www-data` — por isso o problema só aparece no que veio pela linha de comando.
>
> Vale para **qualquer** artisan rodado em produção, não só este: o mesmo root
> deixa `storage/framework/views` e `bootstrap/cache` com dono errado, e aí o
> `www-data` até lê, mas não consegue reescrever no próximo deploy. Se já
> aconteceu, o conserto é `chown -R www-data:www-data storage bootstrap/cache`
> (incidente real em 2026-09-25, importando "Dados • BigQuery • GCP": 150
> páginas e 300 anexos baixados corretamente e inacessíveis até o chown).
>
> O **deploy** já normaliza isso no último passo (`Envoy.blade.php`), então o
> que ele mesmo escreve fica certo sozinho. Uma importação, não: ela acontece
> *entre* deploys e quebra na hora — daí o `sudo -u www-data` continuar sendo a
> regra aqui. E é `chown`, nunca `chmod -R`: o `0700` da pasta de mídia privada
> está certo, e um chmod recursivo deixaria todo documento protegido da máquina
> legível por qualquer um.

**Backup final: um `.zip` por space, e como voltar dele.** O import escreve no
banco, que é coisa viva que gente edita. O `gitbook:archive` escreve um
**arquivo** — que é o que alguém ainda tem daqui a dois anos, quando os spaces
não existirem mais, o token estiver revogado e a pergunta for o que uma página
dizia.

```bash
php artisan gitbook:archive --all                        # um .zip por space
php artisan gitbook:archive --space=<id> --path=/mnt/bkp # um só, noutro lugar
php artisan gitbook:restore backup/Docs--O3Qu….zip       # volta caderno + anexos
php artisan gitbook:restore backup/*.zip --dated         # tudo, como snapshot do dia
```

Sem `--path` os arquivos vão para `storage/app/private/gitbook-archives/`. Um
space cujo `.zip` já existe é **pulado** (use `--force` para reescrever): são
dezenas de spaces e centenas de downloads na API de outra gente, e poder
re-executar depois de uma falha sem pagar de novo pelo que já deu certo é o que
torna o comando usável.

O que vai dentro do `.zip` são as **respostas do GitBook, verbatim** — o
Markdown no dialeto deles, antes do normalizador, com as referências de anexo
intactas — mais os bytes de cada anexo. É de propósito: o arquivo é backup *do
GitBook*, então precisa sobreviver a este app mudar de ideia. Todo conserto que
o normalizador já precisou foi achado contra página real, e um arquivo com o
texto pré-normalizado nunca se beneficiaria do próximo — congelaria os bugs de
hoje como se fossem o registro.

**Restaurando um space de cada vez.** O `.zip` de cada space é independente, e
o nome dele já diz qual é — `Titulo--<spaceId>.zip`:

```bash
ls ~/backup-gitbook                                       # ver o que existe
php artisan gitbook:restore ~/backup-gitbook/Integracoes-Digibee--edu5p1Zks7fwfqwdtWhR.zip
php artisan gitbook:restore ~/backup-gitbook/SCL--hzo9Uk9XElbIp7sog5gU.zip --dry-run
php artisan gitbook:restore ~/backup-gitbook/*.zip         # tudo, um após o outro
```

**Vai criar caderno novo?** Depende do nome, e é a mesma regra do import: o
caderno é resolvido **pelo nome** — o título do space arquivado, ou o que você
passar em `--notebook=`. Se já existe um caderno com esse nome, ele é
**atualizado no lugar** (página casada por título, nada duplicado); se não
existe, é criado. Então restaurar um space que você já importou atualiza o
caderno que está lá, não cria um segundo.

Duas consequências práticas:

- para restaurar **ao lado** do que já existe, sem tocar nele, dê outro nome:
  `--notebook="Digibee (restaurado do backup)"`;
- `--dated` põe cada restauração num caderno `<Space>_imported_DD_MM_YYYY`, que
  é o modo certo para conferir um backup sem mexer no caderno de produção — e é
  o **único** modo que apaga página que o arquivo não tem mais.

Em produção, lembre do `sudo -u www-data` (o restore grava mídia, e vale a
mesma regra do import):

```bash
sudo -u www-data php artisan gitbook:restore /caminho/Space--id.zip
```

Três coisas que valem saber:

- **O `restore` é o mesmo import, com a fonte trocada.** Ele roda o
  `ImportGitbookSpace` de sempre, só que lendo o `.zip` em vez da API — então
  herda tudo: o corte de profundidade, `group` virando página-seção vazia,
  casar página por título (rodar duas vezes atualiza, não duplica) e a
  reescrita dos anexos para `/files/{id}` da **nossa** mídia. Aceita
  `--notebook=`, `--flat`, `--dated` e `--dry-run` como o import.
- **Não toca a rede.** Nem para os anexos: o que precisava de request para
  virar bytes — URL absoluta de CDN, referência para arquivo de *outro* space —
  foi resolvido na hora de arquivar, enquanto a rede ainda existia. Um arquivo
  que só restaura enquanto a coisa que ele faz backup ainda está de pé não é
  backup. Há um teste que restaura com `Http::preventStrayRequests()` ligado.
- **Ele guarda anexo que ninguém cita.** O import só persegue o que a página
  embute, e isso está certo para um import; um backup moldado pelo parser de
  hoje, não. Achado no primeiro space arquivado de verdade: um bloco
  `{% openapi %}`, que o normalizador converte num aviso citando o arquivo em
  vez de renderizá-lo — o spec estava referenciado em prosa e não casava com
  nenhum padrão de anexo. O `index.json` grava tamanho e `sha256` de cada um,
  então dá para **conferir** o arquivo em vez de confiar nele.

Uma limitação conhecida, e nada a fazer por ela: o CDN do GitBook serve imagem
transformada (`Vary: accept`), então o mesmo anexo pode voltar com bytes
diferentes depois que eles otimizam do lado deles — o original pré-otimização
não é alcançável pela API documentada. O que é arquivado é o que o
`downloadURL` devolve, que é também exatamente o que o import já guardava.

**Manutenção da documentação.** Quatro comandos. Os dois primeiros rodam
sozinhos, e os outros dois são para quando aparecer uma suspeita:

```bash
php artisan documentation:search-warm     # prepara os índices de busca (deploy + diário 04:00)
php artisan documentation:web-images      # enfileira a versão leve das imagens que não têm (deploy)
php artisan documentation:secrets-audit   # páginas com valores protegidos danificados (só leitura)
php artisan documentation:solution-links  # refaz o índice de relacionamentos a partir dos diagramas UML
```

- **`documentation:search-warm`** monta o índice de busca de cada caderno
  publicado em `/docs` e de cada caderno com link público, e depois o índice de
  "Todos os cadernos". Sem ele, quem buscasse primeiro pagaria a montagem: até
  ~6 s num caderno grande e ~70 s em "Todos" do zero, com o aviso "Indexando N
  cadernos…" enquanto isso. O que já está pronto não é refeito, só ganha mais 7
  dias de validade. Esse prazo conta a partir de quando o índice foi gravado,
  não do último uso, e é por isso que o comando roda todo dia. Sem nada a montar,
  leva menos de um segundo.
- **`documentation:secrets-audit`** lista as páginas em que o bug antigo de
  numeração dos valores protegidos deixou rastro (ver "Um valor sensível fica
  atrás de um cadeado", em Funcionalidades). Um **BROKEN** é um valor perdido:
  só um backup o tem de volta. Um **SUSPECT** são dois valores iguais na mesma
  página, que pode ser cópia ou repetição de propósito. `--all` lista também as
  páginas sem sinal de dano, com a data do último salvamento, para comparar com
  um backup. `--notebook=<slug>` limita a um caderno. Nunca imprime um valor.
- **`documentation:solution-links`** relê os vínculos `"solution"` dos diagramas
  UML de todas as páginas e reconstrói `uml_solution_links`. Cada gravação de
  página já faz isso para ela mesma; o comando é o reparo (e foi o backfill
  quando os relacionamentos chegaram).

**Logs da Digibee na máquina do dev.** Com a sessão Digibee da própria pessoa,
nunca no servidor (os três recusam rodar em produção; lá a leitura é a tela
**Logs Digibee**, ver Funcionalidades):

```bash
php artisan digibee:monitor:login                          # abre o SSO num Chromium local, guarda a sessão (vale 24h)
php artisan digibee:logs --pipeline=<nome> --since=6h      # execuções; --search=<texto> procura nos payloads
php artisan digibee:logs --message="timeout" --since=2d    # linhas de log em vez de execuções
php artisan digibee:logs --key=<execution-key>             # o log inteiro de uma execução
php artisan digibee:logs --search=<pedido> --collect=r.json # abre todas e grava um relatório
php artisan digibee:mcp                                    # as mesmas leituras por stdio, para o Claude Desktop
```

Tudo o que eles imprimem ou gravam passa antes por `LogRedactor`. Quando a
sessão vence, a resposta é a mesma instrução: rodar o login de novo.

**O agendador, em produção.** O `schedule:run` roda a cada minuto pelo crontab do
**`www-data`**, não do root:

```
* * * * * cd /var/www/isol/public_html && php artisan schedule:run >> /dev/null 2>&1
```

Ele ficou no root até 2026-11-02, e a sincronização do Digibee de domingo deixou
`storage/app/private/digibee-docs/` como `drwx------ root:root`, uma pasta onde o
app nem consegue entrar. Pelo mesmo motivo do `sudo -u www-data` acima: um
comando agendado grava com o dono de quem o roda. Se um comando agendado
precisar escrever **fora** de `storage/`, o arquivo entra no `chown` do deploy
(`Envoy.blade.php`), como já entrou `database/data/digibee_connector_cards.json`,
o único arquivo do git que o app reescreve em produção.

## Papéis de usuário e níveis por módulo

`App\Enums\UserRole` diz só se a conta é **Usuário** ou **Administrador**. O
que um usuário pode fazer é um **nível por módulo** (`App\Enums\AccessModule` ×
`App\Enums\AccessLevel`, gravado em `users.access`):

| Módulo | Cobre |
|---|---|
| Soluções, Pessoas e Empresas | o catálogo |
| Documentação | cadernos e páginas (diagramas UML e cenas incluídos) |
| Especialista em Integrações | `/flowspec`, o corpus de exemplos/diretrizes e os **Logs Digibee** (`/digibee-logs` e as ferramentas de log do MCP) |
| Comitê de Arquitetura | `/submissions` |

Cada módulo tem três níveis:

- **Nenhum** — o módulo não existe para a conta: some do menu, das telas de
  outros módulos, dos endpoints e das ferramentas MCP.
- **Leitor** lê, filtra e exporta tudo do módulo.
- **Editor** cria e altera dentro do módulo. No Comitê, só as submissões que
  criou; no Especialista, só as próprias conversas (o Leitor lê as de todos).

**Toda conta nova** (convite, acesso concedido ou login pela Microsoft) nasce
**Leitor** em Soluções/Pessoas/Empresas e em Documentação, e
**Nenhum** no Especialista e no Comitê — um administrador abre esses dois por
pessoa (`AccessModule::defaultLevel()`). As contas que já existiam antes dos
níveis por módulo mantiveram exatamente o acesso que tinham.

O **Administrador** é Editor em tudo e faz o que não é conteúdo: **excluir**
qualquer registro (inclusive páginas), contas, papéis e níveis de acesso,
vincular pessoas a contas, vocabulário de atributos, publicação de cadernos e
da planilha, valores protegidos, a tela de tokens MCP e a **Sessão Digibee**
(a sessão com que o servidor lê os logs). O **Mapa do
ecossistema**, a base de conhecimento (`/docs`) e a **Conexão MCP** são de
todas as contas, qualquer que seja o nível.

Os níveis são editados por um administrador em **Pessoas → Quem tem acesso** e
no card **Acesso** de cada pessoa. As policies decidem por
`$user->canEdit(AccessModule::…)` e `$user->isAdmin()` — nunca comparando o
enum ou o JSON diretamente. Detalhes em `.claude/rules/roles-and-policies.md`.

Não existe self-registration: toda conta é criada por um admin, que envia um
convite por e-mail (`UserController::store`); a pessoa convidada define a
própria senha pelo fluxo de reset de senha já existente
(`Password::createToken()`/`ResetPasswordController`), sem um sistema de token
separado. O primeiro admin vem do `DatabaseSeeder`
(`admin@leomadeiras.com.br`).

A tela "Usuários" que ficava no menu da sidebar **não existe mais**; do
`UserController` sobraram os dois endpoints que são mesmo sobre a conta e não
sobre de quem ela é — convidar e trocar o perfil. E o convite deixou de ser a
fábrica de contas órfãs do app: ele passa por `GrantPersonAccess::invite()` e
cria a linha do catálogo junto, reaproveitando a pessoa já arquivada naquele
e-mail (`Person::withEmail()`, igualdade dobrada) em vez de duplicá-la. Órfã,
hoje, é o admin do seeder e o que foi cadastrado antes de 2026-09-01.

**O acesso é gerenciado em `/people`, não numa tela de usuários.** Conceder,
trocar o perfil, gerar o link de senha e remover acesso ficam no card **Acesso**
da página da pessoa, ao lado dos sistemas que ela responde — porque acesso é um
fato sobre uma pessoa, e a tela antiga era sobre um e-mail (as tabelas `people` e
`users` não tinham relação nenhuma: o app listava quem entrava e não sabia dizer
quem era). `people.user_id` liga as duas, **opcional nos dois sentidos**: a
maioria das pessoas do catálogo nunca vai logar, e uma conta sem pessoa também é
normal — o `admin@leomadeiras.com.br` do seeder é exatamente isso, e é por ele
que a lista `/people/accounts` continua existindo (é também o único lugar onde se
troca o perfil de uma conta órfã).

Um detalhe que é a feature inteira: tudo isso é `UserPolicy::manage`, **nunca**
`PersonPolicy::update`. Um **Editor** reescreve o cargo, a empresa e os sistemas
daquela pessoa e não pode conceder acesso — os dois moram na mesma página e
obedecem a regras diferentes.

"Conceder acesso" **nunca reaproveita uma conta viva**, nem órfã: se já existe
uma conta com aquele e-mail, o pedido é recusado e aponta para "É a mesma
pessoa", que só vincula. Antes, conceder sobre uma órfã (uma conta do SSO, o
admin do seeder) trocava o perfil dela e gerava um link novo — entregava o
login de outra pessoa a quem recebesse o link.

**O papel também é trocado ali** (`PATCH users/{user}`: o selo de cada linha é
um `x-ui.inline-edit`). Até isso existir o papel só podia ser escolhido no
convite, e qualquer mudança depois era um `UPDATE` no banco de produção — o
único ato administrativo do app sem tela. Uma regra o protege: **ninguém troca
o próprio papel** (um select que tira de você o painel onde você está é uma
armadilha sem ganho, e outro admin sempre pode fazer isso). Não há uma segunda regra
para "o último admin", porque ela seria código morto: tirar o papel de um admin
exige um admin pedindo sobre OUTRA pessoa, o que significa que existem dois — e
um sempre sobra. **Remover acesso** também está nas duas telas — no card da pessoa e na lista
`/people/accounts` —, e a segunda é a que importa: uma conta órfã não tem página
de pessoa, então era a única coisa dela que não dava para desligar em lugar
nenhum. Vale a mesma regra do papel (ninguém remove o próprio acesso), e é ela
que garante que sempre sobra alguém com o painel. O que continua sendo só banco é
**apagar** uma conta de verdade — remover acesso faz *soft delete*, e é o que
"revogar" quer dizer aqui: a pessoa deixa de entrar, e o que ela escreveu
continua apontando para uma linha que existe.

**Desvincular não é revogar, e o card oferece as duas coisas.** Vincular é uma
afirmação sobre identidade — "a conta que entra com este e-mail é esta linha do
catálogo" —, então o inverso dela também tem que ser uma afirmação: `unlink()`
desassocia e para, deixando perfil, senha e link de acesso exatamente como
estavam, e a conta volta para `/people/accounts` como órfã. Por um tempo o único
oposto aparente de "Vincular uma conta que já existe" era "Remover acesso", que
faz *soft delete* — então desfazer um vínculo errado desligava a conta que ele
nomeava: vincular o `admin@leomadeiras.com.br` a uma pessoa e apertar o botão
que parecia o contrário trancou o admin do seeder fora do app, com a senha
padrão deixando de ser aceita. Por isso os dois confirmes **nomeiam a conta**, e
não só a pessoa: qual e-mail para de funcionar era exatamente o que a tela não
dizia no momento de apertar qualquer um dos dois.

E uma conta é apresentada como **credencial** em todo lugar onde ela é oferecida
— as opções do seletor de órfãs são `e-mail · perfil`, e as linhas de
`/people/accounts` começam pelo e-mail —, porque `users.name` é nome de gente:
começar por ele fazia o gesto parecer vincular uma pessoa a outra pessoa. As
duas tabelas **não** foram fundidas de propósito: 105 das 108 linhas de `people`
não têm e-mail nenhum, e a autoridade divide exatamente na fronteira delas (uma
pessoa é escrita por um Editor, uma conta só por um admin).

## Arquitetura em resumo

O app é **server-authoritative** ("HTML over the wire"): o servidor renderiza o
HTML — inclusive as **atualizações parciais** — e o cliente só troca pedaços já
prontos. **Não há framework de renderização no cliente** (React/Vue). A UI é
Blade + JS vanilla organizado em módulos. Isso é uma decisão deliberada, não
falta de ferramenta: o app é majoritariamente CRUD/catálogo (formulários,
listas, filtros) com round-trip ao servidor por ação — cenário em que um SPA
adicionaria hidratação, bundle e um segundo modelo mental sobre o Blade sem
ganho. As telas de fato interativas (o mapa do ecossistema, os diagramas UML e
as cenas) são canvas/SVG imperativo, que um framework tampouco simplificaria.
Se um dia surgir reatividade local complexa, o caminho é **Alpine.js** (ilha
declarativa) ou **Livewire** (componente server-driven) — ambos preservam este
modelo —, nunca um rewrite em SPA.

**Ciclo de uma requisição que muta dados:**

```
Ação do usuário
  → <x-forms.button data-ak-ajax> dispara POST (ajax-post.js, via ajax.js/fetch)
  → Rota nomeada → Controller fino
       ├─ Form Request valida a entrada (nunca $request->validate() inline)
       ├─ Service (lógica ampla) / Action (operação única, DI no construtor)
       └─ response()->json({ message, type, updatableSlots: [Componente::slot()] })
  → ajax-slot.js troca os nós por id e re-inicializa os módulos JS
  → Toast/Modal refletem message/type
```

A mesma action serve HTML (GET normal) e JSON (AJAX) decidindo por
`$request->wantsJson()` — nunca há uma action separada só para o AJAX.

**Edição in place, o mesmo ciclo aplicado a um dado só.** As três páginas de
detalhe são de leitura até você pedir para editar; o que muda em relação ao
ciclo acima é só *o que* dispara e *quanto* volta:

```
[ valor lido ]  duplo clique (ou o lápis / Enter no chip de criar)
      │
      ▼
[ editor ]  um campo com a MESMA tipografia e posição do valor
      │     (sem caixa: o realce de hover fica, mais uma régua de 1,5px)
      │     Enter confirma · Esc cancela · Ctrl+Enter num textarea
      │     clicar fora fecha só se nada foi digitado
      ▼
PATCH/POST  ← payload montado a partir do nome de cada campo, só os do editor
      │
      ▼
{ message, updatableSlots: [DetailHeader::slot($registro)] }
      │
      ▼
ajax-slot.js troca o card inteiro → o editor some junto com o HTML antigo
```

O ↗ ao lado de um valor que aponta para outro registro é o único alvo de
navegação: as palavras pertencem ao editor. Ver `AGENTS.md` § "Inline edit".

**Assíncrono: job + polling, nunca broadcasting.** Toda feature de IA — hoje
seis jobs, acompanhados por UM módulo de polling (`marker-poll.js`, ligado por
`data-ak-poll` no marcador; antes eram quatro cópias, uma por tela) — segue o
mesmo desenho, e ele existe por uma
razão específica: uma geração leva minutos, então a resposta HTTP não pode
esperá-la, e um WebSocket seria infraestrutura nova para um evento por usuário
a cada vários minutos:

```
POST  → cria o registro em `pending`, despacha o job
      → responde já com o slot, contendo um MARCADOR de polling

  ┌── worker ─────────────────┐   ┌── browser ────────────────────────┐
  │ gera, valida, grava       │   │ enquanto o marcador estiver no DOM│
  │ o registro sai de pending │   │ GET .../status a cada ~2,5s       │
  └───────────────────────────┘   └───────────────────────────────────┘

GET .../status
  ainda pending → resposta barata (NÃO monta o slot: seria uma query +
                  render inteiros, a cada tique, jogados fora)
  pronto        → devolve o slot novo, agora SEM o marcador
                  → ajax-slot troca → o marcador some → o polling para

teto de tentativas estourado → Toast de desistência (nunca silêncio infinito)
```

Um job por thread/alvo de cada vez (`WithoutOverlapping`), porque a UI assume
"um turno pendente por vez". Ver `AGENTS.md` § Queue & Jobs.

**Pilares que se repetem no código** (regras completas em `AGENTS.md`):

- **Updatable slots** — primitivo de "reatividade": um Componente de View
  renderiza um trecho, o controller o devolve após a mutação, o cliente
  substitui por id. Ver abaixo.
- **Controllers finos** — lógica ampla em Services, operações únicas em Actions;
  validação sempre em Form Requests; toda mutação passa por `authorize()`/Policy.
- **Fonte de verdade única por domínio** — quem fala com quem vive só no texto
  da documentação (os blocos `{% uml %}`); o índice `uml_solution_links` é
  reconstruído por uma Action a cada gravação da página, nunca escrito à mão
  (ver "Notas técnicas").
- **Assíncrono por job + polling** — features de IA disparam um job e o front
  faz polling do status até sair de `pending`; sem broadcasting (desenho acima).
- **Strict mode do Eloquent** fora de produção — relação não carregada lança
  exceção em vez de lazy-load silencioso (ver "Notas técnicas").

## Sistema de Slots (atualização parcial via AJAX)

**O problema que resolve.** Sem framework de cliente (§ Arquitetura em
resumo), como uma lista/widget volta a refletir o servidor depois de um
create/edit feito num side panel — sem recarregar a página inteira e sem
duplicar a lógica de montagem daquele HTML no JS? A resposta é o *updatable
slot*: um trecho de HTML com um `id` estável que **o servidor sabe
re-renderizar isoladamente** e **o cliente sabe trocar no lugar**. É o
primitivo de "reatividade" do app — reatividade dirigida pelo servidor, não
por um estado espelhado no cliente.

**Por que a lógica de render mora num View Component — e nunca no Model.**
Um Model descreve *dados e regras de domínio*; ele não deve saber que existe
uma grade de cards nem qual `id` de DOM aquele HTML ocupa. Amarrar
`render()`/`slot()` no Model acoplaria o domínio a uma decisão de
apresentação e tornaria impossível ter duas visões diferentes do mesmo
registro. O View Component é exatamente a *costura* entre um pedaço de dado e
**um pedaço específico de HTML** — e, por ser uma classe, ele pode ser
instanciado e renderizado no servidor **fora do fluxo de uma página inteira**,
que é o que a atualização parcial exige. Por isso o método que produz o slot
vive no componente, junto do markup que ele possui, e **nunca** no Model.

**Por que uma trait (`Concerns\Renderable`) e não uma classe-base.** Todo
View Component já estende `Illuminate\View\Component`; não dá para inserir uma
classe-base nossa nessa cadeia sem reescrever a hierarquia do framework. A
capacidade "sei me empacotar como slot" é **ortogonal** ao que o componente é
— vale para uma grade, um cabeçalho, um contador, um chip. Isso é
precisamente o caso de uma trait: composição *horizontal* de um comportamento
compartilhado sobre classes que não têm (nem devem ter) ancestral comum. Ver
`## Concerns (traits)` abaixo para o padrão geral.

**Por que `slot()` é `static`.** O controller devolve `Componente::slot()`
sem precisar conhecer o construtor nem o estado interno do componente — o
contrato é só "me dê `{id, content}` fresco". E, decisivo, **o `id` do DOM
mora dentro do componente que possui aquele markup**, não espalhado por N
controllers; trocar o `id` é uma edição num arquivo só, e nenhum controller
fica sabendo.

**Como funciona, ponta a ponta.** `toSlot($id)` chama
`Blade::renderComponent($this)` para renderizar o componente a uma string e
devolve `['id' => $id, 'content' => $html]`. O controller põe isso em
`updatableSlots`; `resources/js/modules/ajax-slot.js` acha o nó por `id`,
substitui o `outerHTML` e chama `window.initAllModules()` para religar os
hooks `data-ak-*` do HTML novo (§ Frontend). Um `id` que não existe na página
atual é silenciosamente ignorado — por isso é seguro devolver sempre todos os
slots onde o registro *poderia* aparecer (índice **e** cabeçalho de detalhe).

```php
use App\View\Components\Concerns\Renderable;

class Index extends Component
{
    use Renderable;

    // static: o controller chama Index::slot() sem conhecer o componente por dentro;
    // o id do DOM ('catalog-index-slot') mora aqui, junto do markup que ele possui.
    public static function slot(): array
    {
        return (new static)->toSlot('catalog-index-slot');
    }

    public function render(): View
    {
        return view('components.catalog.index');
    }
}
```

```php
// Controller — mesma action serve HTML (GET) e JSON (AJAX)
return response()->json([
    'message'        => 'Salvo.',
    'updatableSlots' => [Catalog\Index::slot()],
]);
```

Ver `App\View\Components\Companies\ResultsCount` como implementação de
referência e `tests/Feature/RenderableTest.php`. IDs podem ser
pipe-separados para substituir vários nós com o **mesmo** HTML
(`toSlot('header-widget-slot|sidebar-widget-slot')`); para devolver slots
*diferentes* de uma mesma mutação (grade + contador + chips, ou índice +
cabeçalho de detalhe), retorne vários itens no array — ver `AGENTS.md`
§ "Multiple *different* slots from one mutation".

## Concerns (traits) — composição horizontal de comportamento

`Concerns` é onde vivem as traits que **compartilham uma capacidade entre
classes que não têm ancestral comum**. Sempre que dois ou mais pontos do
mesmo tipo (dois View Components, dois controllers, dois Form Requests)
precisam do *mesmo* comportamento, mas herança seria errada — porque a
classe-base já é do framework (`Component`, `Controller`, `FormRequest`) e
porque o comportamento é ortogonal ao que cada classe *é* —, ele nasce como
trait em um subdiretório `Concerns`. É o mesmo raciocínio do
`Illuminate\...\Concerns` do próprio Laravel. Onde o app usa isso hoje:

- **`App\View\Components\Concerns\Renderable`** — "sei me empacotar como
  updatable slot" (`toSlot()`). Aplicável a qualquer componente que apareça
  num slot; ver § acima.
- **`App\Http\Controllers\Concerns\*`** (`EditsDocumentation`,
  `AssistsDocumentation`, `BuildsPagesNav`) — as traits guardam o que a tela
  de documentação faz (montar a página do editor, salvar o Markdown, subir
  mídia, o trilho de páginas, o painel e o polling do Assiste IA) e
  recebem do controller só o contexto de rota. Elas eram compartilhadas por
  DOIS controllers, um por tipo de container; com o **Caderno** virando o único
  container sobrou `NotebookPageController`, e a divisão continua valendo pela
  mesma razão: o controller resolve rota, a trait monta o editor.
- **`App\Http\Requests\Concerns\ParsesFlowspecContextInput`** — regras de
  validação + parsing do contexto (solutions citadas, refs de documento)
  reaproveitados por mais de um Form Request do flowSpec.

Quando é herança e não trait? Quando há mesmo uma relação "é-um" e um estado/
contrato comum a compartilhar — mas nesta base isso quase não aparece: a
regra prática é **traits em `Concerns` para capacidade compartilhada,
Services/Actions para lógica de negócio** (§ abaixo).

## Services e Actions — quando cada um

Controllers são finos de propósito (§ Arquitetura). A lógica sai deles para
dois lugares, por *forma* e não por tamanho:

- **Action** = uma operação única, com um verbo, invocada de vários gatilhos.
  Classe com um `handle()` e DI no construtor. `App\Actions\Documentation\
  SyncPageSolutionLinks` (relê os vínculos `"solution"` dos diagramas UML de
  uma página a cada gravação, venha ela do editor, do MCP ou do Assiste IA) e
  `App\Actions\Flowspec\SaveFlowspecExample`/`NormalizeReferenceFlowspec` são
  os exemplos: cada uma faz *uma* coisa, chamada de vários controllers/pontos,
  e por isso merece um objeto testável e injetável em vez de um método privado
  repetido.
- **Service** = lógica *ampla* de um subdomínio, coordenando mais de um passo
  ou consulta. `DocumentationCoverageService` (agrega cobertura por conteúdo
  real), `SolutionRelationshipService` (dobra os vínculos em pares e infere o
  que passa por uma plataforma), `EcosystemMapService` (monta o grafo do
  ecossistema),
  os `Services\Documentation\*` e `Services\Flowspec\*`. Não é "um verbo" — é
  um conjunto coeso de operações de uma área.

Regra de bolso: **se você diria o nome com um verbo no imperativo
("Sincroniza…", "Promove…"), é Action; se diria com um substantivo de área
("…de cobertura", "…do grafo"), é Service.**

## Form components

`resources/views/components/forms/`:

| Componente | Observação |
|---|---|
| `x-forms.input`, `x-forms.select`, `x-forms.textarea` | controles base |
| `x-forms.button` | padrão `data-spinner`/`data-label` interno; prop `variant`: `primary` (verde sólido, CTA principal), `glass` (translúcido, ação secundária), `ghost` (transparente, ações de linha) |
| `x-forms.checkbox`, `x-forms.radio`, `x-forms.radio-group` | seleção |
| `x-forms.label`, `x-forms.file` | rótulo / upload de arquivo |
| `x-forms.field` | wrapper label + hint + erro |
| `x-forms.toggle` | booleano (CSS puro, peer) |
| `x-forms.image-upload` | preview/trocar/remover (reusa `avatar-upload.js`) |
| `x-forms.chips` | seleção múltipla com papel (`chips.js`) |

Todos são exercitados em `tests/Feature/FormComponentsTest.php`. O catálogo
completo — todo componente de `forms/` e `ui/`, com a tag e para que serve — fica
em `/components` (autenticada); um teste (`PageCrawlSmokeTest`) falha se um
componente novo dessas pastas não aparecer lá.

Ao lado deles há a família `x-ui.*` (`resources/views/components/ui/`), que não
são controles de formulário e sim as peças da leitura/edição in place:

| Componente | Observação |
|---|---|
| `x-ui.inline-edit` | o dado que vira editor sob duplo clique; `method="POST"` faz do mesmo componente um "+ Adicionar …" |
| `x-ui.inline-edit-field`, `x-ui.inline-edit-actions` | internos do anterior — um campo (texto/select/textarea/imagem) e o par confirmar/cancelar |
| `x-ui.external-link` | o ↗ de um dado que também aponta para outro registro |
| `x-ui.row-remove` | o ✕ que desvincula uma linha; some enquanto aquela linha está sendo editada |
| `x-ui.add-chip` | o chip tracejado que abre um criador |
| `x-ui.markdown` | Markdown curto renderizado (`MarkdownText`, HTML removido) |
| `x-ui.logo`, `x-ui.avatar` | tile de solução/empresa (cor por categoria) e foto de pessoa |
| `x-ui.empty-state` | lista vazia: ilustração + o que falta + o que fazer; `illustration="x"` resolve `x-illustrations.empty-x` |
| `x-ui.no-results` | lista que os FILTROS esvaziaram (não vazia de verdade): dica + "Limpar filtros" |
| `x-ui.page-header` | eyebrow + título + subtítulo de uma página, dentro de `x-ui.hero-panel` (slots `count`, `description`, `actions`) |
| `x-ui.panel-header` | título + ✕ de um painel lateral |
| `x-ui.status-badge` | a pílula de qualquer enum de status com `label()` e `badgeClass()` |
| `x-ui.solution-chips`, `x-ui.solution-picker` | soluções como chips com link; escolher um conjunto de soluções e salvar |
| `x-ui.copy-field`, `x-ui.public-link` | valor somente leitura + copiar; o link mágico (gerar, copiar, revogar) |
| `x-ui.typing-dots` | o "gerando…" dos chats |

A linha de filtros ativos e o contador de resultados de cada catálogo são uma
subclasse pequena de `App\View\Components\Concerns\FilterChipsSlot` /
`ResultsCountSlot` sobre uma única view (`ui.filter-chips`, `ui.results-count`).

As ilustrações de estado vazio (`resources/views/components/illustrations/`)
são SVGs do [unDraw](https://undraw.co) (licença livre, sem atribuição)
**embutidos** como componentes Blade e repintados nos tokens do app — a cor
primária vira `currentColor`, cinzas/escuros viram `--color-line`/`--color-ink`/
`--color-surface`. Assim não custam requisição, acompanham o tema e não leem
como arte de terceiro colada na tela.

## Layout

Páginas autenticadas usam `<x-layouts.layout>` (rail de navegação escuro +
canvas claro, identidade Leo), que provê os shells permanentes:
`#alert-modal`, `#main-modal`, `#toast-container`, `#side-panel`.

## Sistema de cor "Blocos Leo"

Convenção de cor por **significado**, não decoração. Badges de metadados
seguem um tom semântico por dimensão (ambiente/status → verde suave, cloud →
lima, contrato/criticidade média → âmbar, criticidade alta/crítica →
vermelho, anotações → bege post-it); selos de seção (o bloco mono uppercase
tipo "F3") são blocos verdes sólidos (`bg-accent text-white`). Botões têm 3
variantes por peso (`primary`/`glass`/`ghost`, ver tabela acima). Cinza fica
reservado a papel estrutural (hovers, trilhas, placeholders, texto
terciário). Referência: `Solutions\DetailHeader`,
`resources/views/components/solutions/detail-header.blade.php`.

Duas exceções deliberadas a "verde é a âncora":

- **Categoria tem cor própria.** O chip de categoria e o tile de logo sem
  imagem são coloridos pela família daquela categoria (`App\Support\CategoryPalette`,
  8 paletas `@theme`), não verde — é o único eixo em que distinguir *qual*
  valor à distância vale mais do que reforçar a marca. Verde segue sendo a
  âncora da paleta, uma das 8.
- **O rail de navegação é quase-preto** (`--color-sidebar*`, gradiente
  `#15181d → #05060a`) desde o redesign de 2026-08-04, com o lima só no
  indicador do item ativo. O verde de marca foi rebaixado a acento — não
  removido: continua nos selos, estados e no anel de foco.

## Frontend — módulos JS, delegação e reatividade

Todo o JS vive em `resources/js/modules/` e é registrado em
`window.globalModules` (`resources/js/app.js`). Comportamentos são acionados por
atributos `data-ak-*` no HTML (o `app.js` traz a tabela completa dos hooks).
Antes de criar um módulo novo, confira se um existente já cobre o caso.

**Dois formatos de módulo.** Cada módulo exporta uma função `init()`, mas há
duas famílias:

1. **Delegação pura (a maioria).** O listener é anexado **uma vez** ao
   `document` no carregamento do módulo, fora do `init()`, e casa o alvo com
   `e.target.closest('[data-ak-…]')`. Como o listener é global, ele já pega
   HTML inserido depois — então `init()` é um **no-op** (existe só para manter a
   interface de `globalModules`). Exemplos: `toggle`, `chips`, `side-panel`,
   `execute-filters`.

   ```js
   document.addEventListener('click', (e) => {
       const trigger = e.target.closest('[data-ak-my-thing]')
       if (!trigger) return
       // ...
   })
   export function init() {} // no-op
   ```

2. **Init por-elemento (quando é preciso montar uma instância de biblioteca).**
   O `init()` varre `querySelectorAll('[data-ak-…]')` e monta cada elemento —
   mas precisa ser **idempotente**, porque `init()` roda de novo a cada troca de
   slot (ver adiante). A guarda é um **`WeakSet`** de elementos já
   inicializados. Usado por `docs-editor`, `ecosystem-map`,
   `tabs`.

   ```js
   const initialized = new WeakSet()
   export function init() {
       document.querySelectorAll('[data-ak-docs-editor]').forEach((el) => {
           if (initialized.has(el)) return  // já montei este elemento → pula
           initialized.add(el)
           mount(el)                          // monta só uma vez
       })
   }
   ```

   **Por que `WeakSet` e não `Set`?** Ele guarda os elementos por referência
   **fraca**: quando uma troca de slot substitui aquele nó, o elemento antigo
   fica inalcançável, o garbage collector o coleta **e a entrada some do
   `WeakSet` sozinha** — sem limpeza manual e sem vazamento. Um `Set` comum
   "prenderia" cada nó já visto na memória para sempre. O elemento **novo** (que
   é outro objeto) não está no set → é montado normalmente, que é o desejado.
   O `WeakSet` também mantém esse flag fora do DOM (nada de `data-initialized`).

**Re-inicialização após troca de slot.** Quando `ajax-slot.js` substitui os nós
de um `updatableSlots`, o HTML novo pode conter hooks `data-ak-*` que precisam
de init. Como o swapper é **genérico** (não sabe o que veio no HTML), ele chama
`window.initAllModules()`, que roda o `init()` de **todos** os módulos — barato
porque os de delegação são no-op e os de init-por-elemento são guardados por
`WeakSet`. Para re-init dirigido em fluxos onde você **sabe** o conteúdo
injetado, existe `window.initListOfModules(['toggle', 'chips'])`; use-o em
código próprio, mas **não** troque o `initAllModules` do swapper genérico por
uma lista fixa — qualquer hook fora dela quebraria em silêncio.

**Contrato do `ajax.js`.** `ajaxModule.init(method, url, formData?)` é
`fetch`-based e retorna uma **`Promise<Response>`** (rejeita em `!ok`); não tem
API de `XMLHttpRequest` (`.onload`/`.send()`). Trate sempre como Promise
(`.then/.catch` ou `await`). Detalhes e armadilhas em `AGENTS.md`.

## Funcionalidades

- **Catálogo de soluções** (`/solutions`): listagem com busca/filtros, CRUD via
  side panel. O detalhe de cada solução (`/solutions/{slug}`) tem um cabeçalho
  (`Solutions\DetailHeader`) com nome/descrição, uma ficha de 8 atributos
  (Categoria, Status, Criticidade, Ambiente, Hospedagem, Contrato, Suporte,
  Diretoria), a grade de owners por papel e um bloco de anotações livres.
  Atributos em branco mostram "Não informado" em vez de sumir da ficha, e
  tudo ali é editável na própria página (ver abaixo). Abaixo do cabeçalho,
  um card único reúne os relacionamentos da solução e os cadernos que a
  documentam, lado a lado (ver "Relacionamentos").

  **Excluir uma solução é do admin** (`SolutionPolicy::delete`), e o que está
  em volta dela sobrevive: dono e fornecedor são registros de primeira classe
  aqui — uma pessoa não é filha da solução, e a empresa a solução aponta
  (`vendor_company_id`) em vez de possuir —, então só os vínculos vão junto.
  As interconexões cadastradas à mão e as linhas do índice de vínculos vão
  junto, em cascata, e a confirmação diz quantas interconexões serão removidas.
  Um diagrama UML que vinculava a solução continua desenhando o elemento, agora
  sem vínculo — o texto da página não é tocado.
- **Edição in place nas três páginas de detalhe** (solução, pessoa, empresa):
  a página é de leitura, e cada dado vira editor sob **duplo clique** — ou um
  clique no lápis ao lado, que é o caminho do teclado e do toque. O side panel
  continua existindo para o que um gesto só não expressa (criar do zero,
  editar várias coisas de uma vez). Três regras que valem em todas elas:
    - **Um dado que também é link**: o texto pertence ao editor, a navegação
      vai para um ↗ ao lado. Dois alvos de clique sobre as mesmas palavras é
      justamente a ambiguidade que essa divisão remove.
    - **O editor se parece com o valor que substitui** — mesma tipografia,
      mesma posição, sem caixa: o realce de hover simplesmente fica, com uma
      régua de 1,5px sob o texto. Nada pula quando o editor abre.
    - **As relações também**: owners da solução, sistemas da pessoa, contatos,
      pessoas e sistemas da empresa são criados, trocados e removidos ali
      mesmo, cada card devolvendo seu próprio slot.

  O mesmo gesto vale fora dessas três páginas onde um dado precisa ser lido e
  ajustado no mesmo lugar, como as interconexões no card de Relacionamentos.
- **Atributos gerenciáveis em runtime**: os valores de cada um dos 8 grupos
  (`App\Enums\AttributeGroup`) são registros `AttributeOption` editáveis por
  admin em "Gerenciar atributos" (`/attributes`, sempre dentro da `#main-modal`,
  acionado a partir do form de Solução) — criar/renomear/remover um valor sem
  precisar de migration. Os grupos em si (quais 8 existem) são fixos em código.
- **Link de acesso** (`/access/{token}`): o admin concede acesso na página da
  pessoa e copia um link para mandar por Teams. Ele **abre a tela de definir
  senha e nunca cria sessão** — a implementação óbvia autentica quem abre, e é
  justamente isso que não pode acontecer: um link repassado numa conversa SERIA
  a conta. O privilégio dele é só "você pode definir a senha desta conta"; a
  pessoa entra depois, como qualquer um, e fica com uma credencial própria em vez
  de um link para guardar. Vale 7 dias, é reutilizável dentro deles (é entregue
  na mão — link de uso único aberto no dispositivo errado é chamado de suporte)
  e **morre no instante em que a senha é definida**, senão seria um link de reset
  de senha de sete dias para uma conta viva. Cada abertura gera um token de reset
  novo e curto (60 min), que é o que permite as duas coisas ao mesmo tempo.
  Remover acesso faz *soft delete* da conta: a pessoa deixa de entrar, o que ela
  escreveu continua apontando para uma linha que existe, e conceder de novo
  restaura a MESMA conta.
- **Pessoas e empresas** (`/people`, `/companies`): listagem, CRUD via side
  panel, vínculo pessoa↔solução por papel via `x-forms.chips`. Pessoa tem um
  par `email`/`phone` simples (colunas em `people`) **e** uma lista separada
  de contatos adicionais (`Person::contacts()`, tipo email/telefone/whatsapp/
  outro), editáveis no form pela seção repetível "Contatos adicionais" e, um a
  um, na própria página de detalhe.

  A busca alcança os **três** lugares onde o e-mail de uma pessoa mora:
  `people.email`, o `value` cru dos contatos adicionais (o que faz um telefone
  ser encontrável também) e o e-mail da **conta vinculada** (`users.email`) —
  vincular uma conta é justamente como um endereço se prende a alguém sem a
  coluna dela nunca ser preenchida. Dobrar acento e caixa (`whereFolded()`) é só
  metade de "isso pode ser encontrado"; a outra metade é quais colunas o
  `orWhere` nomeia, e essa não tem macro que acerte por você.
- **Relacionamentos** (no detalhe da solução): quem fala com quem, numa lista
  `[(logo) esta solução] ──▶ [(logo) outra]` — a seta tem uma ponta (quem
  chama) ou duas (mútua), ou nenhuma quando o diagrama só associa as duas.
  Esta solução fica sempre à esquerda, então "──▶" sempre lê "esta chama a
  outra". Cada linha abre "Onde está documentado", com links para a figura na
  página (`#uml-figure-{n}`).

  A fonte é a **documentação**: um participante (sequência) ou elemento
  (diagramas estruturais) de um bloco `{% uml %}` com `"solution": "<slug>"`
  vira um vínculo — e SÓ assim; um rótulo igual ao nome de uma solução não
  vincula nada. Um elemento sem vínculo próprio herda o do grupo mais interno
  vinculado.

  - **O que conta como chamada:** na sequência, `sync`/`async`/`create`/
    `destroy` (o `return` é resposta, não chamada); nos estruturais,
    `directed`/`dependency`/`flow`, e `association` vira "sem sentido
    definido".
  - **Via plataforma:** uma solução da categoria `ipaas` (Digibee, SAP CPI) no
    meio do caminho gera o par de ponta a ponta "via" ela, dentro de UM
    diagrama só — na sequência pela ordem das mensagens (até duas
    plataformas), num estrutural só num leque inequívoco. Cada rota fica
    separada; os pares diretos com a plataforma continuam.
  - **O índice** (`uml_solution_links`, uma linha por chamada) é reconstruído a
    cada gravação da página, venha ela do editor, do MCP ou do Assiste IA;
    `php artisan documentation:solution-links` refaz tudo. Os pares são
    dobrados na leitura por `SolutionRelationshipService`.
  - **Renomear o slug** de uma solução reescreve os vínculos dentro dos blocos
    UML (e só lá); criar uma solução recolhe as páginas que já a citavam.

  Também dá para **cadastrar à mão** (`solution_relationships`, um registro por
  par): "+ Adicionar interconexão" no próprio card, escolhendo a outra solução
  e o sentido (esq/dir/ambos), tudo inline. Editar uma linha documentada cria
  um **ajuste manual** que prevalece sobre a documentação; removê-lo volta ao
  que a documentação diz. Pelo MCP, `set_solution_relationship` e
  `remove_solution_relationship` fazem o mesmo, registrados e reversíveis em
  "Alterações via MCP".

  O card é um fato do catálogo, visível a quem vê a solução; só os links para
  os cadernos pedem o módulo de Documentação. A contagem aparece também na faixa
  do catálogo e na planilha.

- **Mapa do ecossistema** (`/map`): derivado (somente leitura), um canvas
  (`ecosystem-map.js`) **sempre no nível da solução** — um bloco por sistema e
  **uma seta por par de sistemas** (`EcosystemMapService`), lida dos pares
  diretos dos **Relacionamentos** — os documentados nos diagramas UML e os
  cadastrados à mão — e que respeita o sentido de todas as chamadas entre os
  dois (ida, volta ou ambos; sem ponta para uma associação). Um par inferido
  "via" plataforma não é desenhado: repetiria as duas setas que já se encontram
  nela. Não há filtros: o cabeçalho tem só o seletor de visões.

  - **Por ligações** (padrão): órbitas (o mais conectado no centro) ou
    simulação de força.
  - **Por hospedagem**: um container colorido por nuvem/hospedagem, com os
    sistemas dentro (a Cloud ganha; sem Cloud vale a Hospedagem; sem nenhuma,
    "Não informado"). A cor e a imagem de cada container são definidas no modal
    de **Atributos** (grupos Hospedagem e Cloud). Por padrão as setas saem e
    entram nos containers — **uma por ligação** —, com o botão "Setas por
    solução" para desenhá-las entre os sistemas. Essa visão mostra o catálogo
    inteiro, inclusive sistemas sem ligação.

  A busca ("Buscar sistema") marca o sistema com um anel laranja e centraliza
  o mapa nele, até o Esc. Clicar num sistema abre o card dele; numa seta, o
  sentido e os diagramas UML por trás dela (links para as páginas só para quem
  lê a documentação), ou "cadastrado manualmente". O mapa não pertence a nenhum
  módulo: toda conta o lê.
- **Documentação rica (estilo GitBook)**: editor Editor.js persistido como
  Markdown + notação estendida GitBook (`hint`, `tabs`, `embed`, imagens com
  preset de largura) numa coluna `documentation` só de texto — sem tabela de
  blocos separada. Suporta upload/colar/arrastar imagem e arquivo, âncoras de
  heading e atalhos de Markdown (`## `, `- `, `> `, ` ``` `).

  **O contêiner é o Caderno** (`Notebook`, `/notebooks/{slug}`) — um corpo de
  documentação, modelado no *Space* do GitBook —, e ele se relaciona com
  **0..N soluções** (pivô `notebook_solution`). Isso é o ponto do módulo: a
  documentação de uma integração é UM texto lido dos dois lados dela, e o
  contêiner antigo (polimórfico: uma Solução **ou** um grupo avulso) só sabia
  nomear um dono. Zero também é um estado normal — um processo transversal, ou
  um espaço do GitBook recém-importado que ninguém arquivou ainda.

  Uma Solução, portanto, **não tem páginas próprias**: o card "Cadernos" do
  detalhe dela lista os cadernos que a documentam, e o mesmo caderno aparece em
  todas as soluções que ele descreve. Quem pergunta "essa solução está
  documentada?" pergunta `whereHas('notebooks.documentedPages')`.

    - Cada caderno tem uma árvore de 1..N páginas (`DocumentationPage`) com
      **até 5 níveis** — criar/renomear/mover/aninhar/excluir; a rota-índice
      resolve (ou cria) a **primeira página de primeiro nível** e redireciona
      pra ela.

      O limite é a constante `DocumentationPage::MAX_DEPTH`, e é ela que todo
      mundo que barra profundidade lê (`canReceiveChildren()`,
      `canBeNestedUnder()`, as flags que a rail usa por linha e o
      `MoveDocumentationPageRequest`). Mexer nele é mexer nela **e**
      acrescentar um passo de indentação nas três views que desenham a árvore
      (a rail, o índice da doc pública e o card do detalhe da solução): as
      classes de indentação são **literais**, uma por nível, porque o Tailwind
      só compila classe que ele consegue **ver** no fonte — `ml-{{ $n }}` não
      gera nada. O 5 não é arbitrário: é a profundidade do corpus do GitBook
      que o `gitbook:import` traz (dois espaços chegam a cinco níveis), então
      qualquer coisa menor achata a cauda deles em títulos com breadcrumb.
    - `/notebooks` é o catálogo (busca por caderno, página **ou** solução
      vinculada); `/documentation` continua sendo o hub de **cobertura** — o
      que está escrito e, principalmente, quais soluções ainda não têm nenhum
      caderno com conteúdo.

  **Um valor sensível fica atrás de um cadeado, e o texto puro nunca chega ao
  navegador.** `{% secret %}…{% endsecret %}` é o sexto construto do dialeto e o
  único **inline** (um header `Authorization`, uma variável de ambiente, uma
  senha de serviço vivem no meio de uma frase, de uma célula de tabela ou de uma
  linha de código). Quem lê vê um cadeado; o valor sai do servidor por
  `App\Actions\Documentation\RevealPageSecret` e por mais nada, **um valor por
  requisição**, para um admin ou para quem digitar o **código de leitura** do
  caderno (`notebooks.secret_code`, seis caracteres tipo `X6h2dG`, visível e
  rotacionável só no painel Compartilhar).

  O valor pode ocupar várias linhas (uma chave PEM num bloco de código): o
  construto atravessa quebras de linha, mas nunca outro `{% secret %}` ou
  `{% endsecret %}`, então um `{% secret %}` sem fechamento continua texto comum.

  Não é um `<span>` escondido com CSS, e essa é a decisão inteira: marcação que
  entrega o valor e o esconde é venda nos olhos, não proteção — o limite de
  cinco tentativas na frente estaria guardando uma porta com a chave colada do
  outro lado. Três consequências:

    - **Todo mundo recebe marcadores `[[SECRET-<id>]]`, admin incluído.** O editor
      round-trippa o Markdown cru, então uma cópia sem máscara colocaria a
      página inteira de credenciais na tela de quem abriu o arquivo — e no
      "Copiar Markdown", e no `existing_content` guardado da conversa com a IA.
      O admin destrava um valor clicando no cadeado e não digitando nada.
    - **Cinco tentativas por leitor, por caderno, por 12h.** É o limite que
      importa: seis alfanuméricos são ~36 bits. Ele mora na Action e não como
      `throttle:` na rota, porque um middleware contaria os acertos do admin e
      não saberia **limpar** o contador — um código certo compra de volta os
      erros anteriores.
    - **Cada valor é endereçado por um id aleatório** guardado no próprio
      construto (`{% secret id="k3j9x2ab" %}`), não pela posição na página. Até
      2026-10-16 era pela posição, e isso embaralhava páginas: o editor guardava
      a numeração da hora em que a página abriu, e o salvamento automático
      gravava de novo a cada pausa. Acrescentar, apagar ou mover um valor
      renumerava a página, e cada salvamento seguinte punha valores no lugar
      errado, sem erro nenhum. O id não sai do valor (seria um oráculo para
      adivinhar o valor). Marcadores numerados antigos continuam resolvendo, para
      uma aba aberta durante o deploy não estragar a página.
      `documentation:secrets-audit` (em "Comandos") lista o que o bug deixou de
      rastro.
    - **O valor mora dentro de `<code>` mais vezes do que fora**, e é ali que o
      round trip quebrou uma vez: o serializador achatava
      `<code><span class="ak-secret-mark">` em `` `[[SECRET-…]]` `` e o valor
      real era gravado em texto puro. Hoje as duas aninhagens saem numa forma só
      (backticks fora, construto dentro) e o `restore()` **re-embrulha** um
      marcador que perdeu o construto em vez de resolvê-lo — a proteção é do
      servidor, não do cliente.

  **As figuras de uma página moram no texto dela**: um bloco `{% uml %}` ou uma
  cena (`{% scene %}`). Até 2026-11-27 havia também a citação de um desenho do
  catálogo (`{% diagram slug="…" %}`); os desenhos foram convertidos em blocos
  UML e a citação saiu do dialeto.

  **Um link entre duas páginas é `[texto](page:{slug})`, resolvido por LEITOR.**
  É o único construto do dialeto que não é um `{% … %}`: é um link Markdown
  comum com um esquema inventado, e é isso que deixa os dois parsers, a
  ferramenta de link do Editor.js e o "Copiar Markdown" funcionando sem mudança
  nenhuma. `#ancora` sozinho é um heading da página aberta;
  `page:{slug}#ancora`, um heading de outra página do mesmo caderno.

  Ele não é uma URL porque a mesma página tem **dois endereços**:
  `notebooks/{caderno}/{página}` para quem está logado e
  `public-docs/{token}/page/{slug}` para quem tem o link público. Um endereço
  escrito no Markdown está certo para exatamente uma dessas plateias — ou um
  caderno compartilhado cheio de links para a tela de login, ou uma página
  interna cheia de links carregando token. `App\Support\Documentation\PageLinks`
  é o que cada render recebe (`internal()`/`shared()`/`none()`), e ele sobrevive
  a um caderno renomeado, que uma URL guardada não sobreviveria.

  Três consequências:

    - **O escopo é UM caderno, de propósito.** O leitor público só sabe
      responder pelo caderno que o token dele dá, então um link que pudesse
      apontar para fora seria um link que funciona enquanto você edita e morre
      no dia em que o caderno é compartilhado. O seletor é escopado igual.
    - **Slug que o caderno não tem perde o `href` inteiro.** Um `<a>` sem href
      não é link: ele renderiza como as palavras que o autor escreveu — apagar
      uma página nunca estraga a prosa que a mencionava. Apontar para `#` pareceria um link e
      levaria o leitor para o topo da página sem explicação nenhuma.
    - **As âncoras nunca são derivadas no navegador.** O seletor é alimentado
      por `DocumentationSearchService::linkTargets()`, que é uma **leitura do
      índice de busca** — então são as âncoras que o commonmark emitiu de
      verdade, acento e sufixo `-1` de colisão incluídos. Reimplementar o
      slugger no cliente deriva em silêncio: página certa, lugar errado.

  A ferramenta `link` **substitui** a nativa do Editor.js (nomear uma interna em
  `tools` é o jeito suportado) em vez de ficar ao lado dela: "Link" e "Link
  interno" lado a lado seriam duas respostas sutilmente diferentes para o mesmo
  gesto. Ela mantém o campo de URL digitada do upstream e ganha o seletor. E o
  prompt do Assiste IA **nomeia** o construto `page:`, o que não é cortesia: uma
  resposta reescreve a página inteira, então um modelo que só soubesse de
  `[texto](https://url)` "consertaria" um link interno virando URL e o quebraria
  em silêncio. Ele também é instruído a nunca **inventar** slug ou âncora — a
  metade honesta da regra, já que um slug que o caderno não tem renderiza como
  texto sem link.

  A navegação é um **rail à esquerda** com as páginas do caderno, um passo de
  indentação por nível com linha-guia. Ele **abre só o galho que leva à página
  aberta** (`DocumentationPageService::navRows()` decide isso no servidor, então
  o rail já vem certo antes de qualquer JS): num caderno de 133 páginas são 38
  linhas visíveis, não 133. Cada galho tem um chevron, e a barra de rolagem só
  aparece com o mouse sobre a sidebar.

  O título do rail é o nome do caderno, **editável inline** ao lado de um ícone
  de caderno — sem ↗: um caderno é a própria página, então o ícone apontava para
  a tela já aberta. O título da página é editável inline também, na barra de
  cima. Colapsado, o rail dá lugar a `Caderno › Página`, que
  é o que impede de perder o contexto. No
  menu de cada linha estão as mudanças de nível — "Nova subpágina" e
  "Aninhar na página acima" / "Promover um nível" —, oferecidas só quando são
  possíveis (o servidor recusa as outras, e o que ele checa é a **subárvore
  inteira**: uma página com subpáginas só desce um nível se as filhas dela
  couberem no limite). "Promover" sobe **um** nível: uma sub-subpágina vira
  subpágina da avó, não página de primeiro nível. ↑/↓ reordenam a página
  **entre os seus irmãos**, nunca para fora da mãe. Excluir uma página leva as
  subpáginas dela (em cascata, em qualquer profundidade); movê-la para outro
  caderno leva a subárvore toda — e uma subpágina movida sozinha chega como
  página de primeiro nível, já que a mãe ficou para trás.
  Um **link público** ("magic link", por **caderno**) expõe as páginas dele sem
  exigir login. Renderização read-only via `App\Support\GitbookRenderer`.

- **Assiste IA (rascunho por LLM, em formato de chat)**: em qualquer página de
  documentação, um painel lateral é uma
  **conversa** — espelhando o composer do Especialista em Integrações — e não
  um formulário de um tiro só. Cada turno recebe o histórico, o Markdown atual
  do editor e duas espécies de contexto marcadas:

    - os **documentos de contexto** (coleção `context_documents` por
      **caderno** — PDF/imagem/texto, compartilhados por todas as páginas dele);
    - **outras páginas** de documentação como referência (`context_page_ids` na
      mensagem, resolvidas por `ContextPageResolver`).

  As duas existem separadas porque respondem a perguntas diferentes: um
  documento é material que alguém trouxe de fora e pertence ao caderno; uma
  página é documentação que este app já tem, é sempre texto, e está com
  frequência em OUTRO caderno — a página mais útil enquanto se documenta uma
  integração é a que descreve o sistema do outro lado dela. É por isso que esse
  seletor atravessa todos os cadernos enquanto o de **link** não: ler uma página
  uma vez não é a mesma promessa que endereçá-la para sempre.

  Uma página emprestada chega **mascarada** (`SecretText::mask()` — é a quinta
  superfície que entrega o texto de uma página a alguém, e a única em que a
  página lida não é a página editada) e com imagem, arquivo, embed, grade de
  cards, cena e diagrama UML **arrancados**, não congelados (`BlockVault::strip()`): um marcador
  `[[BLOCK-n]]` quer dizer "mantenha este bloco", e esses blocos são de outra
  página. O que não cabe no orçamento é **sinalizado** (`meta.omitted_pages`),
  nunca descartado em silêncio — alguém escolheu aquilo à mão. Os dois limites
  são separados (`max_context_pages`, `page_budget_chars`) porque documento e
  página disputam o mesmo prompt, e uma página desgovernada não pode empurrar
  para fora o PDF que alguém anexou.

  **As duas portas ficam atrás de um só `[+]`** no composer, e as três caixas de
  conversa do app (Assiste IA, Comitê de Arquitetura e Especialista em
  Integrações) são a mesma caixa com o mesmo botão — um redondo e fantasma,
  nunca um clipe de papel, já que é um gesto e não deveria virar três botões.
  Elas chegaram como duas seções rotuladas empilhadas sobre o textarea, e num
  painel de 320px aquilo empurrava a caixa de mensagem para o chão. O menu tem
  exatamente dois itens porque existem exatamente duas portas: colar um texto
  longo é a terceira e não precisa de item, já que vira um documento sozinho.

  Textos entram embutidos no prompt (com orçamento
  de caracteres); PDFs/imagens vão como anexos nativos ao modelo (`laravel/ai`).
  A resposta vem de um job assíncrono (`GenerateDocumentationChatReply`, uma
  geração por alvo de cada vez via `WithoutOverlapping`) com polling.

  Três coisas que fazem o rascunho ser sempre uma proposta, nunca um fato
  consumado: um rascunho vem numa **cerca de 4 crases** dentro da resposta (o
  que deixa a conversa ser conversa e o rascunho ser rascunho no mesmo texto);
  ele só chega ao editor depois de uma **revisão em diff** num modal; e
  enquanto a geração corre o **editor fica travado**, para o rascunho não ser
  aplicado sobre um texto que mudou por baixo. Uma geração em aberto é
  retomada ao recarregar a página — sair do meio dela não perde o resultado.
  Ao lado, um **checklist de requisitos** separa o que falta como *atributo*
  (campo em branco na ficha) do que falta como *conteúdo* (seção que a doc não
  cobre).

  **Três cofres ficam entre a página e o modelo**, cada um por um motivo
  diferente, e todos porque o rascunho reescreve a página INTEIRA — tudo que não
  volta, volta apagado:

    - `[[LIT-n]]` (`LiteralVault`) congela literais opacos — token, hash,
      base64 —, porque o modelo os copia **errado** e erra em silêncio.
    - `[[SECRET-<id>]]` (`SecretText`) congela valores protegidos, porque o modelo
      (e quem está editando) **não pode ler** aquilo.
    - `[[BLOCK-n]]` (`BlockVault`) congela imagem, arquivo, embed, grade de
      cards, cena e diagrama UML, porque o modelo **não sabe escrever** um desses (o `/files/{id}`
      depende de um id que só o upload conhece).

  O terceiro nasceu de um bug de prompt: o sistema proibia `<figure>` e ao mesmo
  tempo exigia a página completa de volta, então numa página com imagem o modelo
  resolvia a contradição **apagando a figura** — inclusive respondendo a um
  pedido que não tinha nada a ver com ela. Um bloco que não volta é **contado**,
  nunca reinserido (um marcador apagado não tem mais posição para onde voltar), e
  a resposta avisa em PT-BR: remover uma imagem é legítimo quando foi pedido,
  então o aviso diz o que falta e deixa o julgamento com quem aperta "Aplicar".
- **Base de conhecimento** (`/docs`): os cadernos que um administrador
  publicou (a coluna "Em /docs" do catálogo de Cadernos), lidos por qualquer
  conta Leo — a maioria chega pelo SSO da Entra. É a mesma tela do link público
  (`DocumentationReader` + `x-documentation.reader-body`), mudando só os
  endereços e o seletor de cadernos na barra de cima.

  A busca (`⌘K`, na barra de cima, inclusive na página inicial) tem um seletor
  **"Caderno"**: **"Todos os cadernos"** ou um só. Ela começa no caderno que
  está sendo lido, ou em todos na página inicial. Em "Todos", cada resultado diz
  de qual caderno vem e abre nele, já na seção. Os chips viram os cadernos, com
  a contagem de cada um. A consulta pode citar o caderno: *"digibee timeout"*
  acha o Timeout do manual do Digibee e não o do SAP. O caderno da página
  inicial fica fora da busca, porque o texto dele já é a própria página inicial.
  É um endpoint só, `GET docs/search?notebook=<slug>` (sem `notebook`, busca em
  todos), e por isso `search` é um slug reservado para cadernos.

  A **página inicial** é a primeira página de um caderno marcado como
  `notebooks.is_home` — escrita no editor como qualquer outra, com imagens,
  avisos e cenas —, ao lado de um menu com **todos os cadernos publicados** e um
  campo **"Filtrar cadernos…"** que procura pelo nome do caderno e pelos
  sistemas que ele descreve (Enter abre o primeiro resultado). A home só vale
  enquanto estiver **publicada**; sem ela, `/docs` mostra os cadernos em cards.
  O caderno inicial é criado **uma vez por ambiente** por
  `KnowledgeBaseHomeSeeder` (`envoy run kb-home` no droplet), a partir de
  `database/data/knowledge-base-home/` (texto + SVGs animados), e o seeder nunca
  mexe numa home que já existe.

- **Cenas animadas**: figuras animadas dentro de uma página, montadas a partir
  do texto dela. No editor, `/` → **"Cena animada"** (uma entrada só no menu
  de blocos) → o bloco abre um seletor com o tipo e a pergunta que ele
  responde → opcionalmente **"Sobre o quê?"** → **"Gerar a partir da
  página"**; ou tudo à mão. O ⋮ do bloco troca o tipo depois. Cinco tipos:

  | cena | a pergunta | como é desenhada |
  |---|---|---|
  | Fluxo em etapas | **em que ordem** as coisas acontecem | cards numerados ligados por setas, um marcador lima percorrendo-as |
  | Antes → depois | **o que muda**, aspecto por aspecto | duas colunas; o novo entra com um brilho lima, o antigo esmaece |
  | Árvore | **o que contém o quê** | organograma (2–4 ramos) ou árvore indentada |
  | Comparação lado a lado | **qual alternativa** atende cada critério | matriz de opções × critérios com ✓ ◐ ✗; a recomendada ganha a faixa lima no fim |
  | Linha do tempo | **quando** cada coisa aconteceu ou vai acontecer | eixo sólido no passado e tracejado no futuro; "Agora" pulsa, o marco é um losango |

  **O modelo escolhe as palavras; o código desenha.** O Gemini Flash
  (`services.documentation_ai`) devolve só um JSON pequeno — quais etapas,
  mudanças, itens, valores ou eventos, em que ordem, qual o principal —,
  validado por um IR por tipo (`StepScene`, `BeforeAfterScene`, `TreeScene`,
  `ComparisonScene`, `TimelineScene`), com uma rodada de reparo e uma saída
  (`{"error": …}`) para a página que não descreve aquilo. Nunca uma
  coordenada, uma cor ou um SVG: o `docs-scene.js` decide tudo isso, então a
  figura nunca sai torta nem fora da marca, e um modelo rápido basta.
  `App\Enums\SceneType` é a chave de tudo; um tipo novo é um caso novo ali, não
  um endpoint novo.

  Cada linha pode ter um **ícone** de um catálogo fechado
  (`resources/data/scene-icons.json`, Heroicons — o mesmo arquivo que o servidor
  valida, o prompt lista, o desenho importa e o seletor do editor oferece). Toda
  figura tem um botão de **pausar** (pausada, mostra a figura completa e
  parada; sob redução de movimento, nem anima). Sem JavaScript, a cena é o seu
  texto — lista, tabela ou lista aninhada —, que também é o que a busca, os
  leitores de tela e o MCP leem. O Assiste IA não pode reescrever uma cena
  (`BlockVault` a congela inteira). Detalhes em `.claude/rules/doc-scenes.md`.

- **Especialista em Integrações** (`/flowspec`): chat que gera o JSON de
  flowSpec Digibee a partir de um pedido em linguagem natural. Contexto **sem
  RAG** — Solutions citadas (explícitas via chips, ou inferidas casando o nome
  no texto), documentação recortada por orçamento de caracteres (páginas das
  Solutions) e 2-3 exemplos de
  um corpus curado por tags (`FlowspecExample`), agora ranqueados também pelos
  **conectores** que o pedido nomeia — uma tag é uma varredura de palavra-chave
  sobre prosa, e três exemplos podiam não ter conector nenhum em comum com o que
  foi pedido. Junto vai a **referência do conector**: o que ele aceita, destilado
  da documentação oficial da Digibee, e como a Leo Madeiras escreve aquilo de
  verdade nos 176 pipelines em produção — ver "Base de conhecimento Digibee" em
  "Notas técnicas". A resposta é gerada em job
  assíncrono (`GenerateFlowspecReply`, uma vez por thread via
  `WithoutOverlapping`) com polling do thread; um loop **normaliza/valida** o
  JSON e re-prompta com os erros concretos até `max_attempts`. Respostas
  conversacionais (dúvidas) sugerem documentação real que possa faltar. O
  corpus de referência (`FlowspecExample`) é curado à parte, num modal de
  "Gerenciar referências" (admin ou editor — é conteúdo; excluir é do admin, `FlowspecExampleController`) — não a partir
  do resultado de uma conversa. Um `CredentialScrubber` barra segredo literal
  tanto no que é gerado (o documento é descartado se um literal sobreviver a
  todas as tentativas do loop) quanto no que é cadastrado no corpus. O
  catálogo de componentes permitidos (`database/data/digibee_component_catalog.json`,
  validado por `DigibeeFlowspecValidator`) é curado à mão a partir do que é
  usado de verdade nos pipelines Digibee da Leo Madeiras — ver "Notas
  técnicas" para a ferramenta que audita esse catálogo contra produção.
- **Ciclo de vida do pipeline** (o painel na mensagem que gerou um flowSpec):
  escrever → implantar → testar → corrigir, em rodadas, com a tela
  acompanhando. É **a primeira coisa do app que alcança o realm da Digibee a
  partir de uma requisição web**, e quase tudo que está escrito aqui existe
  para isso continuar defensável.

  O painel pede o nome do pipeline (sugerido a partir do título da conversa),
  o ambiente, se pode **criar** um que não existe, e o **gatilho** —
  `DigibeeTriggerKind` mais os dois valores que um flowSpec não tem como
  fornecer: o cron de um scheduler e o nome do evento de um `event`. Nenhum
  dos dois é adivinhável e nenhum falha alto se for chutado (um cron errado
  roda na hora errada, um evento inventado assina um tópico que ninguém
  publica), então o Form Request exige cada um junto do seu tipo e
  `exclude_unless` descarta o que foi digitado contra um tipo que não o usa.
  Sem gatilho a plataforma **recusa o deploy** — foram doze runs em produção
  morrendo num 500 sobre "invalid trigger spec" até essa ser a conclusão.

  `RunPipelineLifecycle` é o job, `PipelineRun` a linha que a tela lê. As
  rodadas são **anexadas durante** a execução, não gravadas no fim: cada ciclo
  é um deployment de verdade no realm, e quem está olhando merece vê-los
  acontecer em vez de um spinner que resolve minutos depois.

  **O que ganha uma re-prompta é o projeto inteiro.** Uma rodada pode terminar
  de onze jeitos (`HealingVerdict`) e só **dois** entregam alguma coisa ao
  modelo: casos que rodaram e falharam, e um documento que não passou na nossa
  própria validação. Todo o resto é fato sobre o ambiente, a credencial, a
  plataforma ou o relógio — re-promptar num desses gasta uma tentativa pedindo
  a um modelo de linguagem que conserte o que ele não alcança, e deixa mais um
  deployment para trás num realm onde nada apaga um pipeline e este token não
  apaga um deployment. Por isso as recusas são tão estruturais quanto as
  correções: `Refused` (a requisição nunca chegou a um pipeline), `Unsettled`
  (o deploy não estabilizou no teto — colapsar isso em "quebrado" é como um
  loop começa a reescrever um pipeline que estava só lento), `NotAnswering`
  (404 em tudo), `RefusedAtTheDoor` (401/403 sem credencial dada — a porta,
  não o pipeline), `NotCallable` (subiu saudável, mas um scheduler e um evento
  não têm URL para chamar), `Unproven` (nada falhou e nada provou que
  funciona) e `Stuck` (o modelo devolveu o mesmo documento, então a próxima
  rodada seria um deploy gasto para não aprender nada).

  Três coisas medidas que moldam o formato:

  - **Implantar PUBLICA o pipeline.** `apla-boot-01` nasceu `draft: true`,
    sobreviveu a dois upserts como rascunho e saiu do deploy `draft: false` —
    depois disso a API de design responde `409` a toda escrita. Então o loop
    tem **um deploy por pipeline** hoje, e a saída é uma permissão de token
    (`POST .../pipelines/{id}/draft` é rota real), não código.
  - **O `verdict` fala do PIPELINE; o `status` fala da RUN.** Uma run que
    termina `Done` com veredito `StillFailing` fez o trabalho dela inteiro;
    `Failed` é o job que estourou ou o worker que morreu segurando ele.
    Juntar os dois reportaria fila quebrada como pipeline quebrado.
  - **O agente para no teste, de propósito.** A promoção para produção é uma
    pessoa clicando no painel da Digibee. `AssessPromotion` (Bloco G) não
    promove: ele responde se promover é seguro — exige evidência **verde** (o
    caminho feliz rodou e passou, não uma lista de falhas vazia) e que o que
    está gravado seja **o que foi testado**, porque entre a run verde e o
    clique o canvas pode reescrever o pipeline. E nomeia a **versão**, já que
    um veredito que não diz qual linha promover é um veredito em que ninguém
    consegue agir.

  Uma run que fica sem dono (um `composer dev` reiniciado basta) é reapeada
  por **obsolescência** (`STALE_AFTER_SECONDS`, 30 min) na criação e a cada
  poll — a mesma regra que o chat do flowSpec precisou, pelo mesmo motivo: o
  job que a terminaria não existe mais. E uma run que **assentou** devolve o
  formulário, com o pipeline que já existe como padrão: o erro que este
  trabalho torna mais provável é um cron ou um nome de evento, e nenhum dos
  dois falha antes de **rodar**.

  Pela linha de comando, sem browser: `digibee:pipeline:heal` e
  `digibee:pipeline:readiness` (ambos com `--trigger`, `--cron` e `--event`,
  iguais aos de `digibee:flowspec:ingest`). Nenhum dos dois está em
  `routes/console.php` — ver `.claude/rules/flowspec-pipeline-write.md` para a
  fronteira da credencial e a matriz de teste, e `docs/apla-fase-1.md` para o
  reconhecimento que produziu tudo isso.
- **Cadernos** (`/notebooks`): o catálogo. Um card por caderno com quanto dele
  está escrito e as soluções que ele documenta (chips clicáveis); busca por
  caderno, por título de página **ou** por nome de solução vinculada — é o que
  faz "onde está a doc do SVL?" ter resposta sem saber como o caderno se chama.
  Criar/renomear e vincular soluções vivem num painel lateral; o vínculo também
  é editável de dentro do editor, na barra de cima.

  No card, o lápis e a lixeira respondem a **regras diferentes na mesma linha**:
  `update` (Editor) abre o painel de renomear, `delete` (admin) remove o
  caderno — então a lixeira é uma affordance que falta para um Editor, e não um
  botão que recusa. `notebooks.destroy` existia sem chamador nenhum: a rota não
  aparecia em view alguma, e a única forma de remover um caderno era o banco —
  o que passou a incomodar mais quando a importação virou um caderno por dia. O
  confirme diz o que a exclusão **custa**, e as duas partes são contadas em vez
  de chutadas: quantas páginas vão junto e se um link público que alguém já tem
  para de funcionar. A resposta é o **slot** do catálogo, não o `redirect` que a
  rota mandava antes — do catálogo, redirecionar para o catálogo é recarregar a
  página onde você está e jogar fora os filtros que a URL ainda mostra.
- **Busca da documentação pública** (`⌘K`): o gatilho fica na barra de cima e é
  só o campo; abrir leva a uma **paleta de comandos** (`<dialog>`) com a busca,
  os controles e os resultados.

  O que a torna mais que um localizador são os **escopos** — três interruptores
  que dizem *onde* a consulta procura: `Texto e títulos`, `Tabelas`, `Código`. O
  texto de cada entrada é separado nesses três baldes na indexação, então
  restringir não custa nada em tempo de busca. No caderno "Dados • BigQuery •
  GCP", *"dataset"* dá **72 no total, 70 dentro de tabelas, 4 em prosa e 2 em
  código** — é a diferença entre dar grep num corpus e interrogá-lo.

  A unidade de um resultado é a **seção**, não a página: cada H1–H3 abre uma
  entrada com o corpo daquele heading, e a página carrega só o que vem antes do
  primeiro — então nenhum trecho volta duas vezes. O índice é cacheado por
  **conteúdo** (nunca por `updated_at`, que tem resolução de segundo), e os
  resultados chegam como um slot renderizado pelo Blade, de modo que o texto de
  quem escreveu é escapado no caminho e nunca vira markup.

  Em `/docs`, a mesma paleta busca em **todos os cadernos** de uma vez (ver
  "Base de conhecimento"). Isso não roda a busca de cada caderno em sequência:
  isso custava ~350 ms e ~120 MB por tecla nos 45 cadernos do dev. Roda sobre
  **um índice global compacto**, que uma única consulta prova estar atualizado:
  ~130–170 ms com o Redis. Montar esse índice do zero levava ~70 s, então uma
  requisição monta no máximo ~3 s de cadernos e a paleta pede de novo
  ("Indexando N cadernos…") até completar. Na prática ninguém vê isso, porque o
  `documentation:search-warm` deixa tudo pronto antes (ver "Comandos").

- **Hub de Documentação** (`/documentation`): visão gerencial transversal do
  que está documentado e do que falta. Lista **por caderno** — cada um com as
  soluções que descreve e suas páginas, com um selo por **conteúdo real** (não
  um flag manual), com busca e filtro por status — mais a metade que uma
  listagem por caderno estruturalmente não mostra: **as soluções que nenhum
  caderno cobre ainda**, distinguindo "nada vinculado" de "caderno vinculado,
  mas vazio". Contadores agregados em `DocumentationCoverageService`. Substitui
  o antigo painel de cobertura por 3 toggles booleanos
  (`has_macro_architecture` e afins — aposentados).
- **Comitê de Arquitetura** (`/submissions`): o módulo das submissões ao CATI —
  preparar a proposta, entrevistar quem a traz, gerar o deck e registrar a
  deliberação. A página de uma submissão são quatro abas — **Preparação**,
  **Documento**, **Diagramas** e **Comitê** —, e todas ficam alcançáveis em
  qualquer estágio (`SubmissionStages`): o estágio diz onde a submissão está,
  não o que se pode abrir.

  O documento tem **11 seções** (`SubmissionSectionKey`, de "Resumo da
  proposta" a "Alternativas avaliadas"), cada uma com estado próprio, e um
  **checklist determinístico** (`SubmissionRequirements`) que separa o que
  falta de verdade do que só não foi escrito ainda. O material que sustenta a
  proposta é anexado no composer — upload, link, texto colado ou uma citação do
  próprio inventário (`SubmissionSourceKind`) — e a **entrevista** é um chat
  (`SubmissionChatService`): ele pergunta o que falta, e uma resposta aplicada
  escreve a seção em vez de virar mais uma mensagem.

  A submissão tem **arquitetura própria**: quatro imagens enviadas
  (`SubmissionDiagramKind` — AS IS, TO BE, C4 Contexto e C4 Contêineres), feitas
  na ferramenta que a pessoa já usa. Até 2026-11-27 o AS IS e o TO BE eram
  desenhados num canvas do app, com um comparativo AS IS × TO BE; o desenho
  salvo de cada um virou a imagem enviada. Nada de uma proposta escreve no
  catálogo, porque proposta pode ser reprovada.

  As saídas são três: o documento em Markdown, o texto pronto do chamado no Leo
  Resolve e o **deck `.pptx`** (`resources/cati/cati-template.pptx` +
  `scripts/render_deck.py`, um sidecar em python-pptx). Diagrama entra no deck
  como **imagem**, nunca como forma nativa — forma nativa criaria um
  segundo lugar onde o desenho se edita, e alguém empurrando uma caixa no
  PowerPoint durante a reunião é exatamente a deriva que este módulo existe
  para eliminar.

  Do lado do comitê: conformidade determinística (`ConformanceChecks`), uma
  **prévia adversarial** por LLM (`PreReviewService`) e a deliberação com
  ressalvas rastreáveis. A conformidade e as perguntas do comitê leem os
  **Relacionamentos** da solução, e o deck ganha um slide "Relacionamentos
  documentados" (Solução · Sentido · Via · Origem). Aprovar publica a prosa da
  proposta e a imagem do TO BE no caderno da solução, e **não escreve
  topologia**: quem fala com quem passa a valer quando alguém documenta isso
  nos diagramas UML (ou cadastra à mão). As quatro fases e o raciocínio de
  cada uma estão em `docs/cati-fase-{1,2,3,4}.md`.

- **Servidor MCP** (`POST /mcp`): deixa o Claude, o ChatGPT e o Gemini
  consultarem o inventário como ferramentas — onze tools somente leitura sobre
  soluções (com os relacionamentos), pessoas, empresas e a documentação
  publicada (`App\Mcp\ToolRegistry`; uma delas, `get_code_documentation_guide`, é o
  roteiro para documentar um repositório num caderno e a sintaxe dos diagramas UML
  e das cenas — quem lê o código é o cliente, o app recebe as páginas prontas), mais as quatro de **Logs Digibee** (abaixo), as
  únicas que saem do banco do app e leem uma plataforma ao vivo — por isso
  declaradas com `openWorldHint`. É a única rota do app fora do grupo `web`: sem
  sessão, sem CSRF, sem `auth`.

  São **duas credenciais para dois tipos de chamador**. Uma PESSOA conecta pelo
  OAuth 2.1: em `/mcp/connect` ela copia um endereço, cola no conector do Claude
  Desktop (ou do ChatGPT), entra com a conta Leo e autoriza — nenhum token
  circula, e a conexão lê exatamente o que a conta dela lê no app (um módulo
  em **Nenhum** não tem ferramentas na conexão; a documentação publicada é de
  todos). O app é o
  próprio servidor de autorização: Passport carrega o grant (authorization code
  + PKCE), o registro dinâmico de cliente (RFC 7591) é aberto mas limitado pela
  lista de origens em `config/mcp.php`, e cada pessoa revoga suas conexões na
  mesma tela.

  Quem é **Editor** de um módulo também pode **criar e editar** por lá: soluções,
  pessoas, empresas e os vínculos entre elas, as interconexões entre soluções;
  cadernos, as soluções que eles documentam e as páginas (criar, reescrever,
  mover na árvore). São quinze ferramentas a mais, só para uma conexão OAuth que autorizou o scope
  `mcp:write` na tela de consentimento — conexões antigas continuam só leitura
  até a pessoa reconectar, e um token nunca escreve. Nada é apagado; toda
  alteração fica registrada em nome da pessoa (`mcp_writes`, criptografado, 180
  dias) e um admin a reverte em **Alterações via MCP**, uma a uma ou em lote. O
  texto de uma página vai inteiro e com a `version` lida: se alguém salvou no
  meio — inclusive no editor do app, que agora manda a versão também e recebe um
  409 —, nada é sobrescrito; e um texto que perderia um valor protegido, um
  diagrama UML, um arquivo ou boa parte da página é recusado até a chamada
  repetir exatamente o que se perde. Especificação e as três rodadas de revisão
  em `docs-and-specs/mcp-write-tools.md`.

  Um PROGRAMA sem navegador — um script, um job de CI, um agente — continua com
  o **bearer token**, que um admin cria e apaga em `/mcp-tokens`. O token aparece
  em texto claro **uma única vez**, no momento em que é criado: o app guarda só o
  `sha256` e os quatro últimos caracteres, então um token perdido se substitui,
  não se recupera. Apagar a linha É revogar, na próxima requisição. Diferente de
  uma conta, ele lê o catálogo inteiro — é uma chave entregue a um programa, não
  um perfil.

  O que ele alcança é deliberadamente estreito. Do catálogo, tudo; da
  documentação, **só os cadernos publicados em `/docs`** — a mesma regra que
  aquela tela responde, e um caderno não publicado é invisível inclusive para
  quem tem o token. Valores protegidos (`{% secret %}`) saem mascarados como
  em toda página que este app entrega a alguém, e não existe ferramenta que
  revele um: o texto claro continua tendo uma porta só. Nada é criado,
  alterado ou apagado por ali.

- **Logs Digibee** (`/digibee-logs`, no menu Governança): os logs de execução
  da Digibee de produção (e de `test`), lidos de dentro do iSol por quem não tem
  Claude nem instalação local. A Digibee não oferece caminho oficial para isso:
  o `digibeectl` não tem verbo de logs e nenhum token dela pode receber
  `LOG:READ`. O que lê os logs é a **sessão de uma pessoa** no Monitor, e as
  rotas usadas são uma lista fechada de leituras (`DigibeeMonitorClient::ROUTES`)
  — a sessão é o papel inteiro da pessoa, exclusões em produção incluídas.

  **A sessão vem do navegador de um admin.** Em **Sessão Digibee**
  (`/digibee-session`) há um favorito, "Enviar sessão ao iSol": o admin entra na
  Digibee normalmente pelo SSO, clica nele, e o iSol guarda o token (cifrado,
  em `digibee_monitor_sessions`) depois de conferir o realm, se ainda há tempo e
  se ele lê o Monitor de produção. O token vale 24h e a Digibee não o renova,
  então é um clique por dia; quando vence, quem pesquisa vê "um administrador
  renova" e os admins recebem um e-mail, no máximo um por dia. Um navegador
  **no servidor** chegou a existir e saiu no mesmo dia: o Acesso Condicional do
  Entra recusa o login vindo do droplet. Por enquanto a identidade é a do
  usuário que enviou a sessão; o destino melhor é um usuário Digibee só de
  leitura.

  **A tela.** "Buscar" (termo nos payloads ou nas linhas de log, pipeline,
  ambiente, período como `6h`, `2d` ou `03/11 14:00`) lista as execuções sem
  abrir nenhuma, e "Abrir log" mostra o log inteiro no painel lateral. "Gerar
  relatório com todas" abre até 1000 execuções num job
  (`CollectDigibeeLogReport`) e mostra o resumo por pipeline e versão, status,
  durações, erros agrupados, chamadas HTTP e a linha do tempo, com "Baixar
  JSON". Um relatório por vez, para as respostas do Especialista não esperarem
  atrás de exportação de log.

  **No MCP**, as mesmas quatro ferramentas (contar, buscar, consultar relatório,
  abrir execução), para quem lê o módulo. Dentro de uma requisição HTTP a busca
  abre execuções por no máximo ~30 s e lista o resto como não abertas,
  apontando para a tela; o relatório que ela gera aparece também na tela.

  O que vale para as duas: tudo passa por `LogRedactor` antes de aparecer
  (cabeçalhos `Authorization`, CPF/CNPJ, e-mail e telefone — inclusive dentro
  de JSON escapado dentro de string); como toda leitura chega à Digibee como
  uma conta só, cada consulta é registrada com quem perguntou
  (`DigibeeLogLookup`) e limitada a 20 por minuto por pessoa; relatórios e
  registros somem depois de 10 dias, o mesmo prazo dos logs na Digibee.

  **Na máquina do dev** existe o caminho original, com a sessão da própria
  pessoa: `digibee:monitor:login` abre o SSO num Chromium local e guarda a
  sessão num arquivo `0600`; `digibee:logs` lê com ela; `digibee:mcp` serve as
  mesmas quatro ferramentas por stdio ao Claude Desktop. Os três se recusam a
  rodar em produção. Ver "Comandos".

- **Split Fiscal** (`/split-fiscal`, no menu Governança): um painel visual das
  cinco pipelines do Split Fiscal (`promoberp-nota-entrada`, `-retorno`,
  `promoberp-nota-servico-status`, `-retorno` e `promoberp-baixa-titulo`),
  feito para quem não sabe o que é uma pipeline: os logos do SAP, da Digibee e
  do Promob ERP, um card por processo com cada etapa desenhada como uma trilha
  entre os logos (pontos andando no sentido em que o dado vai, verde/vermelho/
  âmbar pela última execução) e os principais erros nas palavras do próprio ERP,
  os totais do período, um gráfico de atividade e a lista das últimas
  execuções, cada uma com **"Ver envio e resposta"** — os payloads guardados,
  mascarados e sem o XML da nota, sem chamar a Digibee. Na ida, "aceita"
  significa que o Promob ERP colocou na fila; o lançamento é confirmado pelo
  retorno, e um retorno que não chegou aparece como aviso.

  **Quem vê:** qualquer conta da Leo (entra pelo SSO do Entra, como `/docs`) e,
  por **link mágico** (`/public-split-fiscal/{token}`, gerado/revogado por um
  admin em "Compartilhar"), quem é de fora — o time do PromobERP, por exemplo.

  **De onde vêm os dados:** de uma cópia local (`split_fiscal_executions`), que
  o `split-fiscal:sync` preenche **a cada 5 minutos** com a sessão Digibee do
  servidor (a mesma dos Logs Digibee). Uma visita ao painel nunca gasta essa
  sessão. **"Atualizar agora"** roda a mesma leitura na hora, no máximo **uma
  vez a cada 10 segundos para todo mundo** (o botão volta desabilitado com
  contagem regressiva). A tela aberta se atualiza sozinha quando uma leitura
  nova termina. Quais pipelines formam cada processo, e quem envia e quem
  recebe em cada uma, ficam em `config/split_fiscal.php`. Spec:
  `docs-and-specs/split-fiscal-dashboard.md`.

## Notas técnicas não óbvias

- **Erros de validação não seguem o shape padrão do Laravel.** `bootstrap/app.php`
  reformata `ValidationException` para `{message, title, type}` (sem `errors`),
  para casar com o padrão de Toast/Modal do frontend. `assertJsonValidationErrors()`
  não funciona nos testes deste projeto — use `assertStatus(422)` + confira `message`.
  Ver `AGENTS.md` § Error Handling.
- **Strict mode ligado fora de produção** (`Model::shouldBeStrict()`). Acessar uma
  relação não carregada lança exceção em vez de silenciosamente disparar uma
  query. Ver `AGENTS.md` § Eloquent para o padrão de `setRelation()` quando um
  componente filho precisa de uma relação que o pai já tem em mãos.
- **Quem fala com quem vem só do texto da documentação.** Um elemento de um
  bloco `{% uml %}` vincula uma solução apenas com `"solution": "<slug>"`, nunca
  por um rótulo igual ao nome dela, e o índice `uml_solution_links` é
  reconstruído a cada gravação da página. A inferência "via" plataforma roda na
  LEITURA, dentro de um diagrama só, então mudar a categoria de uma solução muda
  a resposta na hora. Ver `.claude/rules/solution-relationships.md`.
- **Um valor protegido tem UMA porta.** O `GitbookRenderer` não tem flag de
  "mostra mesmo assim": o texto puro sai por `RevealPageSecret` e por mais nada,
  o que dá a essa feature um comportamento só para auditar em vez de um público
  para raciocinar. Quem mascara o resto são quatro pontos que já entregavam o
  texto de uma página a alguém, e cada um deles foi um vazamento real até ser
  mascarado: o `<textarea>` do "Copiar Markdown" (autenticado e público), o
  prompt do Assiste IA e o do Especialista em Integrações. O índice de busca não
  precisou de nada — ele indexa o HTML RENDERIZADO, então indexa cadeados.
- **Um bloco de código com cadeado não é colorido.** O `docs-highlight.js`
  reconstrói o bloco a partir do `textContent`, então o `<button>` do cadeado
  voltaria como o texto "valor protegido" — sem alvo de clique e sem explicação
  nenhuma. Um header `Authorization:` num exemplo de request é o caso principal
  do construto, então isso não é canto: `docs-code.js` pula esses blocos, e
  monocromático é a metade mais barata de perder.
- **Nunca peça ao modelo uma regra que ele não pode cumprir.** A proibição de
  `<figure>` no prompt do Assiste IA convivia com "devolva a página completa", e
  numa página com imagem as duas se contradizem — o modelo apagava a figura. A
  intenção estava certa (ele não consegue escrever um `/files/{id}`) e a
  redação, não: isso é argumento para nunca mostrar a sintaxe a ele, não para
  pedir que a deixe de fora de um documento que já a tem. Virou marcador
  (`[[BLOCK-n]]`), como os literais opacos antes dele.
- **Busca e filtros de Soluções/Pessoas/Empresas** rodam via
  `execute-filters.js`/`execute-search.js` sobre `ajax.js` (contrato Promise
  baseado em `fetch`, não `XMLHttpRequest`) — ver `AGENTS.md` § `ajax.js`.
- **Toda superfície de IA reflete o job por polling, nunca broadcasting**
  (Assiste IA, Especialista em Integrações, a entrevista e a prévia
  adversarial do CATI, e o ciclo de vida do pipeline).
  O front dispara a geração, recebe uma URL de
  status e faz polling até o registro sair de `pending` (com teto de tentativas
  + Toast de desistência). O endpoint de status fica barato enquanto pende:
  só monta o slot/resultado quando a resposta chegou, não a cada tick. Ver
  `AGENTS.md` § Queue & Jobs.
- **Base de conhecimento Digibee: duas fontes, e uma não substitui a outra.**
  `digibee_component_catalog.json` é um arquivo estático e versionado — de
  propósito: é o que faz a geração ser reprodutível e testável, então nunca deve
  ser buscado ao vivo durante uma geração. Mas ele só tem **nomes**, e o
  validador não checa `params` fora dos tracks e do upsert do Object Store: um
  parâmetro inventado passa na validação e só quebra quando alguém cola o
  resultado no canvas. Duas fontes fecham isso, e elas respondem perguntas
  diferentes — a documentação oficial diz o que um parâmetro **significa** (tipo,
  padrão, quando aparece), e os nossos pipelines dizem como ele **se chama**: o
  parâmetro documentado como "Verb" é `operation` nos 129 steps `rest-connector-v2`
  reais, e "Send A File" é `sendBinaryFile`. Nenhuma página publicada imprime uma
  chave de JSON, porque a documentação descreve a TELA.
  - `php artisan digibee:docs:sync` espelha `docs.digibee.com` (581 páginas
    guiadas pelo `llms.txt`, ~2 min) em `storage/app/private/digibee-docs/` e
    reconstrói os cards de conector. HTTP público, sem credencial — por isso é
    a metade que **pode** ser agendada dentro do app (`routes/console.php`).
  - `php artisan digibee:docs:import` publica esse corpus como um **caderno**
    ligado à Solution "Digibee (iPaaS)" (630 páginas, re-importação atualiza no
    lugar), então o manual fica pesquisável e anexável como qualquer outra
    documentação daqui.
  - `php artisan digibee:pipelines:pull` exporta os pipelines via `digibeectl` e
    deriva `digibee_tenant_vocabulary.json`. **Nunca roda no servidor**: a
    credencial interativa do `digibeectl` tem escopo de criar/deletar deployment
    em produção e a Digibee não publica alternativa read-only (o produto
    "Digibee APIs" está em beta e cobre só a API de métricas). O periódico mora
    na máquina do dev, que publica o artefato derivado — **o artefato viaja, a
    credencial não.**

  **Rotina de atualização.** A metade da documentação se atualiza sozinha
  (agendada aos domingos, 03:00 e 03:30). A dos pipelines é manual, e é só isto:

  ```bash
  php artisan digibee:pipelines:pull    # ~4 min, precisa do login do digibeectl
  git add database/data/digibee_tenant_vocabulary.json
  ```

  O comando remove do export os pipelines que não existem mais no tenant (mas
  **só depois de uma passada limpa** — um pipeline que ele não conseguiu buscar
  é indistinguível de um que foi apagado), reconstrói o artefato e imprime o que
  mudou, incluindo os pipelines pulados por terem credencial literal. O export
  cru fica em `storage/app/private/` e nunca entra no git; só o JSON derivado
  entra. `--index-only` reconstrói o artefato a partir do export que já está em
  disco, sem tocar no tenant — é o caminho para mexer nas regras de raspagem.

  O que é versionado é só o derivado e escrutinável (`digibee_connector_docs.json`,
  `digibee_connector_cards.json`, `digibee_tenant_vocabulary.json`); o espelho e o
  export ficam em `storage/app/private`, fora do git. O que sobrevive à raspagem
  são **nomes e expressões** (`{{ global.* }}`, `accountLabel` — vocabulário, e um
  global inventado passa na validação e quebra em execução); o que endereça uma
  máquina vira `<endpoint>`, e um pipeline com credencial literal é pulado
  inteiro (6 dos 182 hoje). `flowspec-catalog-audit.php` continua na raiz como a
  auditoria de nomes que sempre foi. Um connector novo ainda ganha muito com um
  exemplo curado à mão em `database/data/digibee_flowspec_examples/` — o card
  ensina o formato dos parâmetros, o exemplo ensina o padrão de uso.
- **`digibee-connection-monitor.flowspec.json` (raiz do repo) é uma pipeline
  Digibee standalone, gerada por IA — não faz parte do runtime do Laravel,**
  no mesmo espírito do `flowspec-catalog-audit.php` acima (fica no working
  tree, fora do app). Testa cada URL de `global.isol-monitor-targets` em
  paralelo (`for-each-connector`), grava o resultado por endpoint via upsert
  em Object Store (`isol-monitor-results`, chave estável por endpoint — evita
  corrida entre iterações paralelas e nunca cresce sem limite, diferente de
  um acumulador em sessão) e, ao final da rodada, monta um relatório único
  (HTML + Teams) num `script-connector`, notificando e-mail e Teams só
  quando há pelo menos um endpoint fora da faixa 200-299 — nunca um
  disparo por endpoint. Segredo (URL do webhook Teams, destinatários,
  conta SMTP) vive em global vars/Accounts do próprio Digibee, nunca no
  JSON, mesma disciplina do `CredentialScrubber` do F8. O corpo enviado ao
  Teams é o genérico `{title, text}`, consumido por um Workflow do Power
  Automate (gatilho "Quando uma solicitação HTTP do Teams webhook é
  recebida", schema gerado a partir desse payload de amostra, seguido de uma
  ação "Postar em um chat ou canal") — a URL do webhook gerada por esse
  Workflow é o valor de `global.isol-monitor-teams-webhook-url`. Todo recurso
  específico deste monitor (global vars, accounts, object store) usa o
  prefixo/infixo `isol`, para não colidir com nomes de outras pipelines do
  mesmo tenant Digibee — exceção: `dgb-internal-object-store-account`, que é
  compartilhado e reaproveitado de outras pipelines reais do tenant, não
  renomeado. Além do loop genérico sem-auth, o flow tem 5 branches
  dedicados e autenticados — SAP (`sap-connector` RFC, leitura `T000`),
  SVL e Viasoft/Construshow (replicam o handshake de login real de
  `get-token-svl`/`get-token-viasoft`), BigQuery (REST autenticado, não o
  `google-bigquery-sql-connector` do catálogo — a única pipeline real com
  esse connector é um rascunho vazio) e SCL/SAP S4 (reachability do host
  apenas, via `block-execution-connector`, para não disparar o
  `CriaPedido` real a cada rodada) — cada um reaproveita a conta de
  produção real do sistema (`sap-user`, `svl-auth`, `bigquery-auth`,
  `viasoft-auth`, `sap-s4-scl`), mesma exceção de não-renomeação do
  `dgb-internal-object-store-account`. Passa limpo pelo
  `DigibeeFlowspecValidator` do F8 (mesma validação do corpus), mas isso
  não substitui testar de verdade dentro do Studio — o agendamento
  (Schedule trigger) é configurado lá, fora deste arquivo. Checklist
  completo de setup (o que criar na Studio, valores, Power Automate) em
  `digibee-connection-monitor.md`; levantamento das conexões reais por
  sistema em `digibee-real-connections-inventory.md`.

## Testando

```bash
composer test
```

Cobertura relevante: `SolutionRelationshipsTest` (o vínculo `"solution"` nos
diagramas UML, o que conta como chamada, a inferência "via" plataforma por rota,
o card e o mapa), `ManualRelationshipTest` (interconexões cadastradas: inline,
o ajuste sobre o documentado e as duas ferramentas do MCP, com o revert),
`EcosystemMapTest` (o mapa: um par por seta e a visão por hospedagem),
`SolutionAttributeInlineUpdateTest` (edição
inline dos 8 atributos), `{Solution,Person,Company}InlineFieldUpdateTest` e
`{Solution,Person,Company}InlineRelationsTest` (edição in place das páginas de
detalhe — campos, upload, e criar/trocar/remover relação), `DetailHeaderSlotTest`
(a mutação devolve o slot da página de detalhe, não só o do índice),
`SolutionWorkspaceCardTest` (o card de relacionamentos + cadernos: dois slots,
o "novo caderno" e os estados vazios ilustrados),
`PersonContactsSyncTest` (sincronização de contatos adicionais),
`DocumentationTest` (editor de blocos; os cards de sub-páginas; e o rail
colapsado no galho em edição),
`NotebookTest` (CRUD do caderno e o vínculo com soluções — inclusive a exclusão
pelo card do catálogo, em cascata por três níveis),
`DocumentationPageMoveTest` (mover página entre cadernos, com a subárvore),
`PublicDocumentationTest` (magic link do caderno),
`DocumentationCoverageTest` (hub de documentação, content-based — solução
coberta *através* de um caderno),
`DocumentationChatTest`/`DocumentationChatServiceTest` (Assiste IA — chat, job,
polling, montagem do prompt e os três cofres: literal opaco, valor protegido e
os blocos que o modelo não pode escrever nem perder), `DocumentationRequirementsTest` (checklist de
requisitos), `FlowspecChatTest`/`FlowspecContextResolverTest`/
`FlowspecGenerationServiceTest` (Especialista em Integrações — chat, resolução de
contexto e loop de normalização/validação), `ColorRefactorTest`,
`PageCrawlSmokeTest` (crawl de todas as páginas seedadas),
`UserInvitationTest` (convite de usuário por admin, fluxo de definir senha **e**
a troca de papel: promover, rebaixar, a recusa do próprio papel e a invariante
do último admin), `ModuleAccessTest` (níveis por módulo: o que o Editor de cada
módulo pode, o que continua sendo do admin — inclusive DELETE, link público e
código de leitura — e a edição dos níveis),
`DocumentationSecretTest` (valores protegidos: cadeado em vez de texto puro nas
quatro superfícies, revelar com código, admin sem código, as cinco tentativas em
12h com o tempo congelado, o magic link, e o round trip pelo editor — inclusive
dentro de `<code>`), `AuthenticationTest` (login/throttle/reset de senha — sem
self-registration; e o 401 em PT-BR de sessão expirada), `PersonAccessTest` (o
card Acesso: conceder, vincular uma conta que já existe, **desvincular** sem
desligar nada, revogar pelos dois lados e o link que leva à tela de senha),
`PersonSearchByEmailTest` (a busca de pessoas achando pelos três lugares onde um
e-mail mora), `DocumentationInternalLinkTest` (o link `page:` resolvido por
leitor — interno, magic link e o slug que o caderno não tem),
`DocumentationContextPageTest` (páginas emprestadas ao Assiste IA: máscara,
blocos arrancados e o que não coube no orçamento),
`PublicDocumentationSearchTest` (a paleta e os três escopos),
`KnowledgeBaseSearchTest` (a busca de `/docs` em todos os cadernos ou num só,
a indexação aos poucos e o `documentation:search-warm`),
`AuditDocumentationSecretsCommandTest` (o que o bug de numeração dos valores
protegidos deixou de rastro), `GitbookImportTest`
(a importação, o snapshot datado e a poda que só ele faz) e a família
`Cati*Test` (o Comitê de Arquitetura: modelo, ingestão de material, checklist,
entrevista, deck, as quatro imagens, conformidade, prévia adversarial e o slide
de relacionamentos).

Do que é mais novo: `SolutionDeleteTest` (o que sobrevive à exclusão e o que a
confirmação conta), `TopologyDiagramRemovalTest`/`CatiCanvasRemovalTest` (as
migrações que aposentaram os desenhos: a trava das citações, a mídia apagada e
o PNG do canvas virando a imagem enviada),
`AttributeOptionCacheTest` (o memo: contagem de queries, rename visível na
mesma requisição, e que `forgetScopedInstances()` o derruba),
`PipelineLifecycleRunTest`/`PipelineHealingTest`/`PipelineReadinessTest`/
`PipelineTestRunnerTest`/`DigibeeDeployTest` (o ciclo de vida: o `TriggerSpec`
que o job entrega ao serviço, os vereditos que **não** viram re-prompta, a
matriz de teste e as guardas do deploy), `HealPipelineCommandTest` (a metade
do ciclo que roda por linha de comando, com `--cron` e `--event`) e
`McpServerTest`/`McpToolsTest`/`McpTokenAdminTest`/`McpOAuthTest` (o servidor
MCP: protocolo, o que cada token pode ler, a administração dos tokens e o
fluxo OAuth — inclusive o 401 quando o guard não roda),
`DigibeeMonitorLogsTest`/`DigibeeLogsMcpTest` (as leituras do Monitor, a
redação em todos os níveis de escape e o MCP local por stdio),
`DigibeeSessionImportTest` (o favorito e as três conferências antes de guardar
uma sessão) e `DigibeeLogsInIsolTest` (a tela, o relatório na fila, as
ferramentas no `/mcp`, quem pode, o registro de cada consulta e o aviso aos
admins quando a sessão vence).
