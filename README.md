# Super Gestão

[![CI](https://github.com/Matheus-Henrique-Santos/super-management-app/actions/workflows/ci.yml/badge.svg)](https://github.com/Matheus-Henrique-Santos/super-management-app/actions/workflows/ci.yml)

SaaS **multi-tenant de compras e estoque** para pequenas empresas. Cada empresa (tenant) cadastra seus fornecedores, produtos e filiais, controla o saldo de estoque por meio de um razão de movimentos imutáveis e repõe mercadorias com pedidos de compra que dão entrada no estoque ao serem recebidos.

O projeto nasceu como um app de estudo ("Super Gestão") e está sendo reconstruído como produto, feature a feature — veja o [ROADMAP](ROADMAP.md).

## Stack

| Camada | Escolha |
| --- | --- |
| Backend | PHP 8.3+, Laravel 13 |
| Banco | PostgreSQL 16 (SQLite em memória nos testes locais) |
| Testes | Pest 4 (feature, unit e testes de arquitetura) |
| Qualidade | Laravel Pint (estilo) e Larastan nível 6 (análise estática) |
| CI | GitHub Actions: Pint, Larastan e Pest em PHP 8.3 e 8.4 contra PostgreSQL |

## Como rodar

Pré-requisitos: PHP 8.3+, Composer e PostgreSQL.

```bash
git clone https://github.com/Matheus-Henrique-Santos/super-management-app.git
cd super-management-app
cp .env.example .env          # ajuste DB_* para o seu PostgreSQL
composer setup                # install + key:generate + migrate
php artisan db:seed           # empresa demo + dono: gestor@example.com / password
php artisan serve
```

## Qualidade

```bash
composer test         # Pest
composer lint:check   # Pint em modo verificação
composer analyse      # Larastan nível 6
```

## Estado atual

- Site institucional (início, sobre nós, contato) com layout Blade único, rodapé compartilhado e página 404 própria.
- Formulário de contato validado por Form Request, com mensagens em português, normalização de nome/e-mail, motivo como enum (`duvida`, `elogio`, `reclamacao`) e limite de 5 envios por minuto por visitante.
- **Multi-tenancy em banco único**: cada empresa é um `Tenant`; registros de negócio carregam `tenant_id` e usam a trait `BelongsToTenant` (escopo global, preenchimento automático, bloqueio de troca de empresa).
- Cadastro em `/cadastro` cria empresa + dono numa transação (CNPJ opcional, gravado só com dígitos, único). Login em `/entrar` com bloqueio após 5 tentativas por e-mail + IP; logout em `/sair`; painel da empresa em `/painel`.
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

## Decisões técnicas

- **Reconstrução sobre o esqueleto do Laravel 13** em vez de atualizar versão a versão a partir do Laravel 10: o app original tinha pouco código de domínio, e o esqueleto novo (`bootstrap/app.php`, sem Kernels) elimina boilerplate.
- **Migrations consolidadas.** O projeto não tem dados em produção, então as migrations antigas de idas e vindas (fornecedores, produtos, unidades, filiais) foram descartadas. Essas tabelas voltam redesenhadas — com `tenant_id`, valores em centavos e restrições no banco — nas features 4 a 6.
- **Enum string em vez de inteiro posicional** para o motivo do contato: o valor gravado é legível no banco e não muda se a ordem das opções mudar.
- **Modo estrito do Eloquent fora de produção** (`Model::shouldBeStrict`): lazy loading e atributos desconhecidos falham cedo no desenvolvimento e nos testes.
- **Banco único com `tenant_id`** em vez de um banco/schema por empresa: o público-alvo são muitas empresas pequenas, e uma base só mantém migrations, backups e relatórios simples. O isolamento fica no código (escopo global testado) e, nas próximas features, em índices compostos com `tenant_id`.
- **Código e banco em inglês, interface em português.** Rotas públicas mantêm os caminhos em português (`/sobre-nos`, `/contato`).

## Licença

MIT.
