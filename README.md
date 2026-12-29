# Super Gestão

[![CI](https://github.com/Matheus-Henrique-Santos/super-management-app/actions/workflows/ci.yml/badge.svg)](https://github.com/Matheus-Henrique-Santos/super-management-app/actions/workflows/ci.yml)

SaaS **multi-tenant de compras e estoque** para pequenas empresas. Cada empresa (tenant) cadastra seus fornecedores, produtos e filiais, controla o saldo de estoque por meio de um razão de movimentos imutáveis e repõe mercadorias com pedidos de compra que dão entrada no estoque ao serem recebidos.

O projeto nasceu como um app de estudo ("Super Gestão") e foi reconstruído como produto em 12 entregas, cada uma com testes e CI verde.

**Destaques:** isolamento multi-tenant que falha fechado · razão de estoque append-only com saldo travado por linha · recebimento de pedido idempotente · auditoria imutável garantida por trigger no PostgreSQL · importação CSV em fila com erro por linha · API REST com tokens por permissão e contrato OpenAPI testado · ambiente completo em Docker Compose.

<p align="center">
  <img src="docs/images/painel.webp" alt="Painel da empresa com valor do estoque, itens abaixo do mínimo, pedidos a receber e últimas atividades" width="49%">
  <img src="docs/images/pedido-recebido.webp" alt="Pedido de compra recebido, com itens, recebimentos e estoque atualizado" width="49%">
</p>
<p align="center">
  <img src="docs/images/reposicao.webp" alt="Sugestão de reposição por filial e fornecedor, com quantidade sugerida e geração de pedido rascunho" width="66%">
  <img src="docs/images/painel-celular.webp" alt="Painel da empresa no celular" width="25%">
</p>
<p align="center"><sub>Telas reais do teste de ponta a ponta do CI, com dados fictícios.</sub></p>

## Stack

| Camada | Escolha |
| --- | --- |
| Backend | PHP 8.3+, Laravel 13, Livewire |
| Banco | PostgreSQL 16 (SQLite em memória nos testes locais) |
| Testes | Pest 4 (feature, unit e testes de arquitetura) |
| Qualidade | Laravel Pint (estilo) e Larastan nível 6 (análise estática) |
| API | Laravel Sanctum (tokens com abilities), OpenAPI 3.1 |
| Infra | Docker (Apache + PHP 8.4), Compose com fila, agendador, PostgreSQL e Mailpit |
| CI | GitHub Actions: Pint, Larastan e Pest em PHP 8.3 e 8.4 contra PostgreSQL; smoke test da stack Docker |

## Rodar localmente

O caminho mais curto é o Docker: um comando sobe o app, a fila, o agendador, o PostgreSQL e o Mailpit, migra o banco e semeia a empresa demo.

**Login de desenvolvimento:** usuário `Matheus`, senha `123` (dono da empresa demo). Também existe `gestor@example.com` / `password`. A tela de login aceita usuário ou e-mail. O usuário `Matheus` só é criado com `APP_ENV=local` (ou `DEV_SEED_USER=true`) e nunca em produção; a regra de senha forte do cadastro continua valendo para todos os outros.

### Windows (PowerShell + Docker Desktop com WSL2)

```powershell
git clone https://github.com/Matheus-Henrique-Santos/super-management-app.git
cd super-management-app
powershell -ExecutionPolicy Bypass -File .\dev.ps1
```

Funciona no Windows PowerShell 5.1 (o que vem no Windows 10/11) e no PowerShell 7.x — o CI roda o script e os testes dele nas duas versões num Windows de verdade (workflow `dev.ps1 no Windows`). `.\dev.ps1 Help` lista os comandos; sem o Docker Desktop instalado ou aberto, o script para com uma mensagem dizendo o que fazer. Nos exemplos com `curl`, use `curl.exe` no PowerShell: lá `curl` é apelido do `Invoke-WebRequest` e aceita outros parâmetros.

### WSL / Linux / macOS

```bash
git clone https://github.com/Matheus-Henrique-Santos/super-management-app.git
cd super-management-app
./dev.sh
```

Os dois scripts conferem se o Docker e o Compose v2 estão instalados e rodando, criam o `.env` a partir do `.env.example`, sobem a stack, esperam o healthcheck e mostram a URL e o login.

| O quê | Onde |
|---|---|
| App | <http://localhost:8010> |
| Login | **`Matheus`** / **`123`** (ou `gestor@example.com` / `password`) |
| E-mails (convites, alertas de reposição, contato do site) | <http://localhost:8035> (Mailpit) |
| Parar | `./dev.sh down` ou `.\dev.ps1 -Acao Down` (o banco é mantido) |

Outros comandos: `./dev.sh status` (containers e se o app responde), `./dev.sh logs [serviço]`, `./dev.sh reset` (apaga o banco e recria os dados de exemplo; pede confirmação). No Windows: `.\dev.ps1 -Acao Status`, `-Acao Logs [-Servico queue]` e `-Acao Reset [-Sim]`. No WSL, mantenha o projeto dentro do Linux (ex.: `~/projetos`), não em `/mnt/c` — o script avisa, porque o Docker fica bem mais lento lá.

Cada projeto do portfólio tem portas próprias, para rodarem juntos na mesma máquina: Super Gestão 8010 (e-mails 8035), Meus Gastos 8020 (8045), Torque 8030 (8055) e controlador_agendas 8040/8041 (8065). Para mudar, edite `APP_PORT` e `MAILPIT_PORT` no `.env`; os scripts avisam se a porta já estiver em uso. As portas ficam presas a `127.0.0.1` e o PostgreSQL não é publicado.

- Token para a API: `docker compose exec app php artisan api:token matheus@supergestao.test --ability=catalog:read --ability=stock:read`.

Uma única imagem roda nos três papéis (`CONTAINER_ROLE`): `app` (Apache, migra e semeia a demo ao subir), `queue` (worker da fila — importação CSV, e-mails) e `scheduler` (alerta diário de reposição). Fila e agendador só sobem quando o app está saudável, então nunca disputam a migração. A `APP_KEY` do `compose.yaml` serve só para esta stack local. Em produção o seeder não cria a empresa demo nem o `gestor@example.com`; atrás de proxy reverso, informe os IPs em `TRUSTED_PROXIES` para os limites de tentativa usarem o IP real do cliente.

### Validar no seu PC

Um comando sobe a stack (se ainda não estiver no ar) e percorre, num Chromium de verdade, os mesmos fluxos do e2e do CI com o login **Matheus / 123**: página inicial e login (senha errada e certa), senha esquecida e trocada (com o outro navegador desconectado), fornecedor com CNPJ inválido e válido, filial, produto com custo por fornecedor, pedido de compra do rascunho ao recebimento, saldo no estoque, reposição, auditoria, equipe, token de API criado na tela (permissões e revogação) e as telas principais no celular.

```bash
./dev.sh validate          # WSL / Linux
./dev.sh validate video    # grava um vídeo por fluxo, para assistir depois
```

```powershell
.\dev.ps1 Validate         # Windows (PowerShell 5.1 ou 7)
.\dev.ps1 Validate Video
```

O modo `video` roda os mesmos fluxos mais devagar, com uma pausa em cada tela importante, sem abrir janela nem usar o mouse, e deixa em `validacao/<data>/videos/index.html` os vídeos em ordem (`01-paginas-publicas-e-login.webm`…). Ele não tira prints nem confere acessibilidade; isso fica para a validação normal.

Precisa, além do Docker, do **Node.js 20+** (Windows: `winget install OpenJS.NodeJS.LTS`; WSL: `nvm install --lts`). Na primeira vez o script instala as dependências de `e2e/` e baixa o Chromium do Playwright (~150 MB, alguns minutos); depois a validação leva cerca de um minuto. No WSL, se o Chromium reclamar de biblioteca do sistema: `cd e2e && sudo npx playwright install-deps chromium`, uma vez.

Ao final aparece o resumo e onde está o resultado, numa pasta nova por execução (fora do Git):

```text
Validação: 6/6 fluxos ok
Relatório: validacao/2026-12-17_2110/relatorio/index.html
Prints:    validacao/2026-12-17_2110/screenshots
```

| Em `validacao/<data>/` | O que é |
|---|---|
| `relatorio/index.html` | relatório do Playwright: cada fluxo, passo a passo, com tempo e erro; abra no navegador |
| `screenshots/` | um print de cada tela importante, numerados na ordem do fluxo (`03-painel.png`, `10-pedido-recebido.png`, `20-mobile-painel.png`, …) |
| `falhas/` | só quando algo falha: print da tela no momento do erro e o *trace* (`npx playwright show-trace <arquivo>.zip`, dentro de `e2e/`) |
| `resultado.json` | o mesmo resultado em JSON |

O código de saída é 0 quando tudo passou e diferente de 0 quando algum fluxo falhou (`FALHOU` com o nome do fluxo) ou não rodou por vir depois de uma falha. Cada execução cria fornecedor, filial, produto e pedido novos e pode rodar quantas vezes quiser no mesmo banco; para voltar ao zero, `./dev.sh reset -y`.

### Sem Docker

Pré-requisitos: PHP 8.3+, Composer e PostgreSQL.

```bash
cp .env.example .env          # ajuste DB_* para o seu PostgreSQL
composer setup                # install + key:generate + migrate
php artisan db:seed           # empresa demo, login Matheus / 123 (APP_ENV=local), fornecedores, produtos, filiais, saldo inicial e um pedido parcialmente recebido
php artisan serve
```

## Qualidade

```bash
composer test         # Pest
composer lint:check   # Pint em modo verificação
composer analyse      # Larastan nível 6
```

Testes de ponta a ponta (Playwright) rodam contra a stack Docker já de pé: login `Matheus`, cadastro de fornecedor, filial e produto, pedido de compra do rascunho ao recebimento, saldo no estoque, token pela tela e leitura pela API, e as telas principais no celular. O CI roda o próprio `./dev.sh validate` (e depois o `.\dev.ps1 Validate`, no mesmo banco) e guarda prints e relatório no artefato `e2e-screenshots`; para rodar na sua máquina, veja [Validar no seu PC](#validar-no-seu-pc).

## Arquitetura

```mermaid
flowchart LR
    subgraph Acesso
        T[Tenant] --> U[Usuários e papéis]
        U --> I[Convites]
        U --> K[Tokens de API]
    end
    subgraph Cadastros
        S[Fornecedores] --- PS{{Custo e prazo por fornecedor}} --- P[Produtos]
        W[Filiais]
    end
    subgraph Estoque
        L[(Razão de movimentos<br/>append-only)] --> SL[Saldos por filial]
    end
    subgraph Compras
        PO[Pedidos de compra] --> R[Recebimentos idempotentes]
        RP[Reposição] -->|gera rascunho| PO
    end
    P --> L
    W --> L
    R -->|entrada| L
    SL --> RP
    PS --> RP
    A[(Auditoria append-only)]
    S & P & W & PO & U -.-> A
    API[/API v1/] --> P & S & SL & PO
```

- **Camadas**: controllers e componentes Livewire só validam e autorizam; regras de negócio ficam em *actions* (`App\Actions\*`) e serviços de domínio (`StockLedger`, `ReorderPlanner`), reaproveitados por telas, API, jobs e comandos.
- **Invariantes no banco também**: `CHECK` de quantidades e valores, índices únicos compostos com `tenant_id`, trigger que bloqueia `UPDATE`/`DELETE` no log de auditoria.
- **Testes**: Pest com PostgreSQL no CI (feature, unit e arquitetura), incluindo isolamento entre empresas, máquina de estados dos pedidos e o contrato da API.

## Funcionalidades

- Site institucional (início, sobre nós, contato) com layout Blade único, rodapé compartilhado e página 404 própria.
- Formulário de contato validado por Form Request, com mensagens em português, normalização de nome/e-mail, motivo como enum (`duvida`, `elogio`, `reclamacao`) e limite de 5 envios por minuto por visitante. Cada mensagem é gravada e segue por e-mail, em fila, para o endereço de `CONTACT_INBOX`; responder a esse e-mail fala direto com o visitante.
- **Multi-tenancy em banco único**: cada empresa é um `Tenant`; registros de negócio carregam `tenant_id` e usam a trait `BelongsToTenant` (escopo global, preenchimento automático, bloqueio de troca de empresa).
- Cadastro em `/cadastro` cria empresa + dono numa transação (CNPJ opcional, gravado só com dígitos, único). Login em `/entrar` com bloqueio após 5 tentativas por e-mail + IP; logout em `/sair`; painel da empresa em `/painel`.
- **Senha**: "Esqueci minha senha" por e-mail (mesma resposta para endereço sem conta, link de 60 minutos que vale uma vez, criptografado na fila) e troca em `/conta/senha` pedindo a atual. A senha nova desconecta os outros aparelhos e gera um aviso por e-mail; os tokens de API, que são das integrações da empresa, continuam valendo, a não ser que o dono marque "Revogar também os meus tokens de API" (na troca e no link do e-mail), que os apaga na mesma transação da senha. Na stack local, o login `Matheus` volta à senha `123` sempre que o app reinicia.
- **Papéis e convites**: proprietário, gestor e operador por empresa; equipe em `/equipe` (gestor só visualiza, operador recebe 403); convite por e-mail com link assinado que expira em 7 dias e vale uma vez; troca de papel e remoção de membros sem deixar a empresa sem proprietário.
- **Fornecedores** em `/fornecedores`: lista Livewire com busca por nome, nome fantasia (acentos não fazem diferença) ou CNPJ (com ou sem pontuação), paginação e lixeira; cadastro e edição com CNPJ validado, inclusive no formato alfanumérico; operador só consulta.
- **Produtos** em `/produtos`: SKU único por empresa, preço em centavos, unidade, estoque mínimo/máximo, dimensões e peso; custo, prazo de entrega e código no fornecedor para cada fornecedor que vende o item; busca por nome (sem diferenciar acentos) ou SKU, lixeira (só vai para lá produto sem saldo e fora de pedidos em andamento); operador só consulta.
- **Filiais e estoque**: filiais em `/filiais` (código único por empresa, quantidade de itens e unidades em estoque); em `/estoque`, saldo de cada produto na filial com alerta abaixo do mínimo, movimentações paginadas com filtro por produto (inclusive os já excluídos) e registro de entrada, saída, transferência entre filiais e ajuste de inventário (este só para proprietário e gestor).
- **Pedidos de compra** em `/compras`: rascunho com fornecedor, filial de entrega e itens (custo copiado do cadastro do fornecedor quando deixado em branco); envio e cancelamento por proprietário ou gestor; recebimento total ou parcial por qualquer papel, que dá entrada no estoque da filial; lista filtrada pelos pedidos que aguardam entrega, aviso dos rascunhos ainda não enviados e contador no painel. Pedido enviado sem previsão recebe a data pelo prazo de entrega cadastrado com o fornecedor.
- **Reposição** em `/reposicao`: produtos abaixo do mínimo por filial, já descontado o que está a caminho, agrupados por filial e fornecedor de menor custo, com botão para gerar o pedido rascunho (proprietário e gestor); alerta diário por e-mail aos gestores com o comando agendado `stock:reorder-suggestions`.
- **Importação CSV** em `/produtos/importar` (proprietário e gestor): cria ou atualiza produtos pelo SKU em lotes processados na fila, com progresso ao vivo e relatório de erros por linha e coluna.
- **Painel** em `/painel`: valor do estoque (saldo × menor custo de fornecedor ativo, com aviso dos itens sem custo), itens abaixo do mínimo por filial e zerados, pedidos aguardando entrega com valor a receber e atrasados; para o proprietário, as últimas atividades.
- **Auditoria** em `/auditoria` (só proprietário): quem criou, alterou, excluiu ou restaurou fornecedores, produtos, pedidos, filiais e membros, com os campos antes e depois; filtros por pessoa, tipo de registro e período.
- **API REST v1** em `/api/v1` ([OpenAPI](docs/openapi.json)): tokens criados e revogados pelo proprietário em `/equipe/tokens`, cada um com permissões explícitas; catálogo, filiais, saldos por filial e pedidos de compra (consulta e criação de rascunho), sempre restritos à empresa do token.
- Healthcheck em `/up`.

## Multi-tenancy

```
request ──► auth (sessão) ──► CurrentTenant ──► TenantScope: WHERE tenant_id = ?
                                   ▲
job/comando ── runAs($tenant) ─────┘
```

- `App\Tenancy\CurrentTenant` responde "para qual empresa este request/job está agindo". Por padrão vem do usuário autenticado, resolvido sob demanda (funciona antes ou depois do route model binding, sem depender da ordem de middleware). Jobs e comandos usam `runAs($tenant, fn () => ...)`, que restaura o contexto anterior mesmo com exceção. É um binding `scoped`, zerado a cada request e job.
- `App\Tenancy\BelongsToTenant` aplica o `TenantScope` a todas as consultas — inclusive route model binding, então um id de outra empresa na URL vira 404 — preenche `tenant_id` na criação e lança `TenancyViolation` se alguém tentar gravar em outra empresa ou mudar o `tenant_id` de um registro existente.
- **Falha fechada**: sem empresa no contexto, as consultas não retornam nada (em vez de retornar tudo) e criar registro lança exceção. `Model::withoutTenancy()` existe para código de plataforma e deixa a intenção explícita.
- `tenant_id` nunca é aceito por mass assignment: não está no `$fillable` e o modo estrito do Eloquent transforma a tentativa em erro nos testes.
- Usuários pertencem a uma empresa mas **não** usam o escopo global: o login precisa achar o usuário pelo e-mail antes de saber a empresa. O e-mail é único na plataforma inteira.

## Papéis e convites

| Papel | Ver equipe | Convidar, mudar papel, remover |
| --- | --- | --- |
| Proprietário (`owner`) | sim | sim |
| Gestor (`manager`) | sim | não (403) |
| Operador (`operator`) | não (403) | não (403) |

- O papel é o enum `App\Enums\TenantRole`, gravado em `users.role` e fora do `$fillable`: só muda pelas actions da equipe. As permissões ficam em dois Gates (`view-team`, `manage-team`) aplicados nas rotas e nos Form Requests.
- **Convite** (`App\Actions\Team\InviteMember`): grava um `Invitation` da empresa (com escopo de tenant) e envia por e-mail, em fila, uma URL assinada temporária (`URL::temporarySignedRoute`) que expira junto com o convite. Convidar o mesmo e-mail de novo substitui o convite anterior, e o link antigo para de funcionar.
- **Aceite** (`App\Actions\Team\AcceptInvitation`): o middleware `signed` barra link adulterado ou vencido (403). Depois, numa transação com `lockForUpdate`, o convite precisa existir, estar pendente e o e-mail ainda estar livre; caso contrário a resposta é 410. Empresa, papel e e-mail vêm do convite gravado — nada disso é lido do formulário.
- **Sempre há um proprietário** (`App\Actions\Team\OwnerGuard`): rebaixar ou remover o último proprietário é recusado. As linhas dos proprietários são travadas na transação, então dois proprietários rebaixando um ao outro ao mesmo tempo não deixam a empresa órfã.
- O usuário não usa o escopo global, então as rotas da equipe ligam `{member}` explicitamente aos usuários da empresa atual: um id de outra empresa vira 404, assim como convites de outra empresa (escopo do `Invitation`).
- A notificação carrega só valores simples (URL, nomes, papel, validade) em vez do model: o worker da fila não tem empresa no contexto e não conseguiria recarregar um model com escopo de tenant.

## Fornecedores e CNPJ

| Papel | Consultar | Cadastrar, editar, excluir, restaurar |
| --- | --- | --- |
| Proprietário e gestor | sim | sim |
| Operador | sim | não (403) |

- **`App\Support\Cnpj`** é um value object imutável: normaliza o que foi digitado (remove `. / -` e espaços, maiúsculas), confere os dígitos verificadores e formata (`11.222.333/0001-81`). Já aceita o **CNPJ alfanumérico** que a Receita Federal emite desde julho de 2026 (IN RFB 2.229/2024): os 12 primeiros caracteres podem ser letras, cada caractere vale `ASCII − 48` no cálculo e os dois verificadores continuam numéricos — com isso o mesmo algoritmo serve aos dois formatos. Sequências repetidas (`00.000.000/0000-00`) são recusadas.
- O cast `AsCnpj` grava sempre os 14 caracteres normalizados e devolve o value object; um CNPJ inválido lança exceção antes de chegar ao banco. A regra `ValidCnpj` dá a mensagem amigável no formulário.
- **Único por empresa**: índice `unique (tenant_id, cnpj)` no banco — duas empresas podem cadastrar o mesmo fornecedor. A validação procura duplicados com o escopo do tenant, incluindo a lixeira, e orienta a restaurar o registro excluído; se dois cadastros simultâneos passarem pela validação, o índice decide e o erro volta para o campo.
- **Soft delete** com restauração pela lixeira: fornecedores vão ser referenciados por produtos e pedidos de compra, então nunca somem fisicamente.
- Telas com **Livewire** (`SupplierTable` e `SupplierEditor` com Form Object `SupplierForm`). As rotas autorizam a página pela `SupplierPolicy`, e cada ação Livewire autoriza de novo, porque é uma requisição separada que não passa pelo middleware da rota. Ids de outra empresa somem no escopo do tenant e viram 404.

## Produtos e custos por fornecedor

- **Dinheiro em centavos inteiros.** O schema antigo usava `float` em `preco_venda`. Agora preço e custo são `bigint` em centavos, lidos pelo value object imutável `App\Support\Money`, que aceita o que as pessoas digitam (`12,5`, `1.234,56`, `19.90` colado de outro sistema), nunca é negativo e formata em `R$ 1.234,56`. A regra `ValidMoney` dá a mensagem amigável no formulário.
- **SKU** normalizado (maiúsculas, espaços viram hífen), restrito a letras, números, `.`, `-` e `_`, e único por empresa com índice `unique (tenant_id, sku)` — produtos na lixeira continuam ocupando o SKU, e a validação orienta a restaurá-los.
- **Estoque mínimo ≤ máximo** (máximo opcional) é validado no formulário, conferido no evento `saving` do model e garantido por `CHECK` no PostgreSQL, junto com preço e custo não negativos — nenhum caminho de código (seeder, tinker, import) consegue gravar um produto incoerente.
- **Quantidades inteiras na unidade do produto** (`un`, `kg`, `g`, `cx`, `m`, `l`): quem vende a granel escolhe a unidade menor. Isso mantém o razão de estoque em aritmética exata.
- **Dimensões em colunas** (`length_mm`, `width_mm`, `height_mm`, `weight_g`) no próprio produto; a antiga tabela 1:1 `produto_detalhes` foi descartada.
- **Custo por fornecedor** na pivot `product_supplier` (custo em centavos, prazo de entrega em dias, código do item no fornecedor), lida como `$product->suppliers` → `$supplier->terms`. A pivot não tem `tenant_id`, então a action `SyncProductSuppliers` é o portão: todo fornecedor precisa ser visível pelo escopo do tenant **e** pertencer à empresa do produto, senão lança `SupplierUnavailable` sem gravar nada. O formulário valida antes (`exists` restrito à empresa e a fornecedores ativos, sem repetidos). Vínculos com fornecedores na lixeira são preservados ao editar, então restaurar o fornecedor traz os custos de volta.
- Produto e vínculos são gravados numa única transação; SKU duplicado em cadastros simultâneos cai no índice e volta como erro do campo.

## Filiais e razão de estoque

- **O razão é a fonte da verdade.** Cada mudança de estoque é uma linha em `stock_movements` (tipo, quantidade com sinal, saldo resultante, motivo, usuário). `stock_levels` guarda o saldo atual por produto × filial só como cache de leitura, sempre atualizado na mesma transação do movimento — o saldo é igual à soma dos movimentos, e há teste para isso.
- **`App\Inventory\StockLedger` é o único ponto de escrita**: `receive`, `issue`, `adjust` (recebe a quantidade contada e grava só a diferença) e `transfer`. Cada operação cria a linha de saldo se faltar (`INSERT ... ON CONFLICT DO NOTHING`, então primeiros movimentos simultâneos não colidem), trava com `SELECT ... FOR UPDATE` e só então lê o saldo — duas saídas concorrentes fazem fila em vez de ler o mesmo saldo antigo.
- **Sem estoque negativo**: a checagem acontece com a linha travada e lança `InsufficientStock` (a tela mostra o saldo disponível); um `CHECK (quantity >= 0)` no PostgreSQL é a última barreira.
- **Transferência tudo-ou-nada**: as duas pernas (saída e entrada, ligadas por `transfer_id`) são gravadas na mesma transação, e as duas linhas de saldo são travadas sempre na ordem do id da filial, o que evita deadlock entre transferências em sentidos opostos.
- **Movimentos imutáveis**: o model recusa `update`/`delete` (`ImmutableStockMovement`) e um trigger no PostgreSQL bloqueia `UPDATE`/`DELETE` até por SQL direto. Erro se corrige com um ajuste, que fica no histórico.
- **Permissões**: todos os papéis registram entrada, saída e transferência (é o trabalho do operador); ajuste de inventário reescreve o saldo e exige o gate `adjust-stock` (proprietário ou gestor). Filiais nunca são excluídas, porque o histórico aponta para elas.

## Pedidos de compra

- **Máquina de estados explícita** (`PurchaseOrderStatus`): rascunho → enviado → recebido parcialmente → recebido, e cancelado a partir de qualquer estado não final. As transições permitidas ficam no enum; `transitionTo()` registra a data de cada passo e o model recusa no `updating` qualquer outra mudança de status, até um `forceFill` direto. Um `CHECK` no PostgreSQL limita os valores possíveis.
- **Ações pequenas e transacionais** em `App\Actions\Purchasing`: `CreatePurchaseOrder`, `SubmitPurchaseOrder`, `CancelPurchaseOrder` e `ReceivePurchaseOrder`. Todas começam travando a linha do pedido (`SELECT ... FOR UPDATE`), então envio, cancelamento e recebimentos do mesmo pedido acontecem em fila e cada um vê o status gravado pelo anterior.
- **Numeração por empresa** (`PC-000001`): o próximo número é calculado com a linha do tenant travada, de modo que pedidos simultâneos esperam um pelo outro em vez de colidir no índice único `(tenant_id, number)`.
- **Custo congelado no pedido**: cada item copia o custo do fornecedor (`product_supplier`) na criação, ou usa o informado; mudar o cadastro depois não reescreve pedidos já feitos. Valores em centavos, total calculado pelos itens.
- **Recebimento idempotente**: cada entrega gera um `purchase_receipt` com uma chave UUID única por pedido. A tela gera a chave ao abrir o formulário (propriedade `#[Locked]`, o cliente não altera) e só troca depois de um recebimento bem-sucedido — clique duplo ou requisição repetida devolvem o recebimento já gravado sem tocar no estoque.
- **Nunca acima do pedido**: com o pedido travado, cada linha é comparada com o pendente (`OverReceipt`); qualquer erro desfaz a entrega inteira. As entradas passam pelo `StockLedger` (motivo "Recebimento do pedido PC-…"), em ordem de produto para não haver espera cruzada de locks, e cada item do recebimento aponta para o movimento de estoque que gerou.
- **Cancelar não apaga o que chegou**: o razão é imutável; o saldo recebido permanece e uma devolução seria um novo movimento.
- **Permissões**: proprietário e gestor criam, enviam e cancelam; o operador consulta e registra recebimentos (é quem confere a mercadoria na porta). As regras de status ficam no domínio; a Policy só responde "quem".

## Reposição

- **Cálculo** (`App\Purchasing\Replenishment\ReorderPlanner`): uma única consulta cruza produtos × filiais da empresa, soma o saldo (`stock_levels`, zero quando não há linha) e o pendente de pedidos abertos **para a mesma filial** (rascunho, enviado e recebido parcialmente; cancelados e recebidos não contam). Se a soma fica abaixo do mínimo, sugere repor até o máximo — ou até o mínimo quando o produto não tem máximo. Produtos na lixeira ou com mínimo zero ficam de fora.
- **Fornecedor sugerido**: o de menor custo cadastrado em `product_supplier`, ignorando fornecedores na lixeira; empate vai para o menor prazo de entrega. Produto sem fornecedor continua aparecendo (a falta não some), mas não vira pedido.
- **Pedido rascunho sem duplicar** (`DraftReorderPurchaseOrder`): recalcula as sugestões daquela filial e fornecedor com a linha da empresa travada — o mesmo lock da numeração de pedidos — e cria o rascunho pelos custos do cadastro. Como rascunhos contam como "a caminho", dois cliques simultâneos geram um pedido só; o segundo recebe `NothingToReorder` e a tela avisa.
- **Alerta diário**: `stock:reorder-suggestions` roda às 07:00 (America/Sao_Paulo) com `withoutOverlapping()` e `onOneServer()`; para cada empresa com algo a repor, envia aos proprietários e gestores um e-mail em fila com até 10 itens e o link da tela. Empresas sem faltas não recebem nada. Aceita `--tenant=slug` e `--dry-run`.
- O tenant é passado explicitamente ao planner (não vem do usuário logado), porque o comando roda sem sessão; as consultas filtram `tenant_id` em todas as tabelas envolvidas.

## Importação CSV de produtos

- **Arquivo**: até 2 MB e 10.000 linhas, cabeçalho `sku,nome,unidade,preco,estoque_minimo,estoque_maximo` em qualquer ordem. O leitor (`App\Catalog\Import\ProductCsvReader`) detecta vírgula ou ponto e vírgula, remove o BOM e converte Windows-1252 para UTF-8 — o que o Excel em português realmente salva. Coluna faltando, desconhecida ou repetida recusa o arquivo na hora, antes de criar a importação.
- **Fila**: `StartProductImport` grava a importação e despacha um `Bus::batch` de jobs `ImportProductRows` com 100 linhas cada. Jobs não têm usuário logado, então cada um age explicitamente pela empresa da importação (`CurrentTenant::runAs`); o callback `finally` do lote marca a importação como concluída ou com falha.
- **Uma transação por bloco**: produtos, linhas de erro e contadores do bloco são gravados juntos, com a importação travada. Se o job cair e for repetido, nada é contado duas vezes.
- **Erro por linha, não por arquivo**: cada linha é validada com as mesmas regras do formulário (`ProductRowValidator`) e cada problema vira um registro em `product_import_errors` com linha, coluna e mensagem; as demais linhas seguem.
- **Upsert pelo SKU da empresa**: SKU normalizado (`cx 40` = `CX-40`); existentes recebem só as colunas do arquivo (descrição, dimensões e fornecedores ficam como estão); um SKU igual em outra empresa nunca é tocado. SKU repetido no próprio arquivo vale na primeira ocorrência e é reportado nas seguintes — assim dois blocos nunca escrevem o mesmo produto. Produto na lixeira não é recriado: a linha pede para restaurá-lo.

## Auditoria e painel

- **Trait `Auditable`** nos models auditados: eventos `created`, `updated`, `deleted` e `restored` viram uma linha em `activity_log` na mesma transação da alteração. Só os campos que mudaram são gravados, com o valor bruto antes e depois; campos ocultos do model, senha, token e timestamps nunca entram.
- **Append-only de verdade**: o model recusa update e delete, e no PostgreSQL um trigger recusa também SQL direto.
- **Snapshots em vez de chaves estrangeiras**: o log guarda id e nome de quem fez e o rótulo do registro (`CX-40 — Caixa`, `PC-000042`). Remover um membro ou renomear um produto não reescreve nem quebra o histórico — e um `ON DELETE SET NULL` esbarraria no próprio trigger.
- **A empresa vem do registro**, não da sessão: cadastro, jobs de importação e comandos agendados também ficam registrados, como "Sistema".
- **Painel em três consultas agregadas** (`App\Panel\DashboardMetrics`), filtradas por `tenant_id`: valor do estoque, faltas e pedidos abertos. Um teste confere que o número de consultas não cresce com o catálogo.

## API REST v1

Para integrações (ERP, planilhas, scripts). Contrato em [`docs/openapi.json`](docs/openapi.json) (OpenAPI 3.1) — um teste compara rotas, métodos e permissões com o documento, então ele não fica para trás.

| Método e rota | Permissão do token |
| --- | --- |
| `GET /api/v1/products`, `GET /api/v1/products/{id}` (com custos por fornecedor) | `catalog:read` |
| `GET /api/v1/suppliers`, `GET /api/v1/suppliers/{id}` | `catalog:read` |
| `GET /api/v1/warehouses`, `GET /api/v1/stock-levels` (filtros `warehouse_id`, `product_id`, `below_minimum`) | `stock:read` |
| `GET /api/v1/purchase-orders` (filtro `status`), `GET /api/v1/purchase-orders/{id}` | `purchasing:read` |
| `POST /api/v1/purchase-orders` — cria **rascunho** | `purchasing:write` |

```bash
curl -H "Authorization: Bearer $TOKEN" "http://localhost:8010/api/v1/stock-levels?below_minimum=1"
```

- **Tokens Sanctum com permissões explícitas**, nunca o curinga `*`; validade opcional (30, 90 ou 365 dias). O segredo aparece uma única vez e o banco guarda só o SHA-256; o prefixo `sg_` permite que scanners de segredo reconheçam um token vazado.
- **Duas camadas de autorização**: a permissão do token e o papel de quem o emitiu (as mesmas Policies das telas). Tokens morrem quando o dono é rebaixado ou removido.
- **Isolamento igual ao das telas**: o usuário do token alimenta o `CurrentTenant`, então o escopo global vale na API sem código extra — registro de outra empresa responde 404, e fornecedor, filial ou produto de outra empresa num pedido respondem 422.
- **Só token, nunca sessão**: `sanctum.guard` vazio, então um navegador logado não chama a API.
- **Respostas previsíveis**: sempre JSON (inclusive 401/403/404/429 sem cabeçalho `Accept`), valores em centavos (`{"cents": 390, "formatted": "R$ 3,90"}`), paginação de 25 (máx. 100) e limite de 60 requisições por minuto por token.
- **Rascunho, não envio**: a API cria o pedido como rascunho; mandá-lo ao fornecedor continua sendo decisão de uma pessoa, no sistema.

## Decisões técnicas

- **Reconstrução sobre o esqueleto do Laravel 13** em vez de atualizar versão a versão a partir do Laravel 10: o app original tinha pouco código de domínio, e o esqueleto novo (`bootstrap/app.php`, sem Kernels) elimina boilerplate.
- **Migrations consolidadas.** O projeto não tem dados em produção, então as migrations antigas de idas e vindas (fornecedores, produtos, unidades, filiais) foram descartadas. Essas tabelas voltam redesenhadas — com `tenant_id`, valores em centavos e restrições no banco — nas features 4 a 6.
- **Enum string em vez de inteiro posicional** para o motivo do contato: o valor gravado é legível no banco e não muda se a ordem das opções mudar.
- **Modo estrito do Eloquent fora de produção** (`Model::shouldBeStrict`): lazy loading e atributos desconhecidos falham cedo no desenvolvimento e nos testes.
- **Banco único com `tenant_id`** em vez de um banco/schema por empresa: o público-alvo são muitas empresas pequenas, e uma base só mantém migrations, backups e relatórios simples. O isolamento fica no código (escopo global testado) e, nas próximas features, em índices compostos com `tenant_id`.
- **Papel na tabela `users`** em vez de uma tabela pivot usuário×empresa: cada pessoa pertence a uma única empresa (e-mail único na plataforma), então a pivot só adicionaria joins. Se um dia a mesma pessoa precisar acessar várias empresas, o papel migra para a pivot `memberships`.
- **Equipe com controllers e Blade; Livewire nos cadastros**: a tela de equipe é formulário + lista sem interação em tempo real. Fornecedores e produtos usam Livewire pela busca e paginação reativas; as páginas continuam sendo views Blade comuns que embutem os componentes, o que mantém layout e autorização de rota iguais ao resto do app.
- **Código e banco em inglês, interface em português.** Rotas públicas mantêm os caminhos em português (`/sobre-nos`, `/contato`).

## Licença

MIT.
