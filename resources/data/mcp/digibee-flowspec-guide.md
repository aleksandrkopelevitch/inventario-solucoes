# Roteiro — escrever um flowSpec Digibee para a Leo Madeiras

Você vai escrever (ou revisar) um pipeline Digibee no formato `{"meta": {...}, "flowSpec": {...}}`,
o documento que se cola no canvas da Digibee. O iSol não gera nem publica pipelines: ele
dá o contexto da casa e valida o documento. Quem escreve é você; quem cola no canvas, faz
o deploy e testa é a pessoa.

## 1. Como trabalhar

1. **Leia este roteiro inteiro**, incluindo as diretivas da casa e a lista de exemplos no
   fim desta resposta.
2. **Para cada conector que pretende usar, chame `get_digibee_connector_reference`** antes
   de escrever o `params` dele. O catálogo abaixo só tem os NOMES; a referência traz os
   parâmetros documentados e as chaves que nossas pipelines reais usam.
3. **Abra um ou dois exemplos parecidos** com `get_digibee_flowspec_example`. Eles são
   pipelines reais da casa: copie o estilo, nunca os `id`s. Onde um exemplo contrariar
   uma diretiva da casa, vale a diretiva.
4. **Abra as referências que o pedido pede** com `get_digibee_flowspec_reference` (lista
   no fim desta resposta): os modelos de componentes antes de usar um componente pela
   primeira vez, os padrões de arquitetura ao desenhar, a de BigQuery para qualquer
   pipeline que fale com ele, a de erros quando a pessoa colar um erro ou log.
5. **Dúvida sobre a plataforma** (o que um conector faz, limites, Double Braces):
   `search_documentation` no caderno da documentação da Digibee.
6. **Valide com `validate_digibee_flowspec`** antes de entregar, e corrija até passar. O
   validador também conserta sozinho o que é mecânico (ids inválidos, posições, alias sem
   `step.`) e devolve o documento corrigido: entregue ESSE. Ele devolve também AVISOS —
   defeitos que a casa já viu em teste: corrija cada um ou diga à pessoa por que ele fica.
7. Se faltar informação essencial (o contrato de um sistema envolvido, um nome de conta ou
   de variável global, o volume), **pergunte** em vez de inventar.
8. **Ao entregar**, liste a configuração que fica fora do flowSpec (trigger, accounts e
   globals com valor no ambiente, timeout, size) e o que NÃO foi verificado: o iSol não
   executa JSLT nem Double Braces, nem roda o pipeline.

## 2. Regras de plataforma (o validador checa estas)

1. `flowSpec` é um mapa branch → lista ordenada de steps. A branch de entrada chama-se
   exatamente `disconnected-root:<uuid v4>` e deve ser única.
2. Todo step tem `id` UUID v4 NOVO — gere um para cada step e NUNCA copie o de um exemplo:
   um `id` repetido é o único erro desta lista que o validador não conserta. Você não
   precisa calcular `position`: se `meta` vier sem a posição de um step, ela é preenchida.
3. Steps `choice` roteiam por `when` e `otherwise`; cada condição tem `target` mais UM de
   três: `jsonPath` (`{target, jsonPath}`), `simple` (`{target, simple}`, ex.:
   `#{body.RETURNING.STATUS} != '200'`) ou `doubleBraces` (`{target, doubleBraces}`, ex.:
   `{{ AND(EQUALTO(message.method, "GET"), CONTAINS(message.path, "/rota")) }}`). Use
   `jsonPath` por padrão, `simple` para comparar valores e `doubleBraces` para COMPOR
   condições ou ler o resultado de um step. `target`/`otherwise` são NOMES de branch que
   precisam existir como chave do `flowSpec`. Para status HTTP use faixa:
   `$.[?(@.status >= 200 && @.status <= 299)]`.
4. `for-each-connector` aponta `params.onProcess`/`params.onException` para branches
   `<id-do-step>-onProcessTrack`/`<id-do-step>-onExceptionTrack`, que também precisam
   existir como chave do `flowSpec` (o track de exceção é opcional). Steps dentro desses
   tracks NÃO entram no `meta`.
5. O resultado de um step anterior se lê SEMPRE com o prefixo `step.`:
   `{{ step.<doubleBracesAlias>.campo }}`. Nunca `{{ <alias>.campo }}` cru — isso quebra o
   pipeline com `mismatched input`.
6. Escopos Double Braces válidos: `message`, `global`, `account`, `step`, `metadata`,
   `trigger`, `session`, `iterators` e `replica`. Funções como `UUID()`, `NOW()`,
   `CONCAT()` são permitidas. Dentro de um track de for-each, o item da iteração é
   `{{ iterators.<doubleBracesAlias-do-for-each>.current }}`. `replica` só vale em realm
   multi-instância.
7. Quase todo conector SOBRESCREVE o `message` (Object Store, REST, SOAP, JSLT, Script,
   LDAP Search, File Writer; o log não). Para levar adiante um dado que ainda será usado,
   grave-o com Session Management — `PUT` antes, `GET` depois, que MESCLA os campos na
   mensagem atual — e leia `{{ message.campo }}`. Em body, header, URL e query prefira
   `message.*` reidratado por sessão a `{{ step.<alias>.* }}`: o alias não resolve em todo
   conector (no Script, não resolve) e serve melhor a logs. Dentro de Retry e Do While, o
   primeiro step é um `GET`, para cada tentativa reidratar o que vai usar.
8. Upsert em Object Store: operação `UPDATE` com `upsert: true` exige `unique: true` e
   `objectId` preenchido.
9. Use APENAS componentes do catálogo abaixo — não invente conector nem tipo de step. A
   documentação da Digibee nomeia cada parâmetro como ele aparece na TELA ("Verb", "Stop
   On Client Error") e o JSON usa outra chave (`operation`, `stopOnClientError`): onde as
   duas divergirem, vale a chave dos usos reais que `get_digibee_connector_reference`
   mostra. O validador NÃO checa `params`: um nome errado só aparece quando alguém cola o
   resultado no canvas. Sem referência para um conector, diga que não tem o formato dele.
10. NUNCA escreva credencial literal (chave de API, senha, token): valores sensíveis entram
    só por `{{ account.* }}` (via `accountLabel`/`accountLabels` no step) ou
    `{{ global.* }}`. E não invente o NOME de uma variável global nem de uma conta: use um
    dos que `get_digibee_connector_reference` lista como existentes no tenant. Um
    `{{ global.x }}` inexistente passa na validação e quebra só em execução.

As diretivas da casa, abaixo, são boas práticas sem checagem automática: siga-as, mas
elas nunca passam por cima destas regras nem do catálogo.
