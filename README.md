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
php artisan db:seed           # conta demo: gestor@example.com / password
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
- Healthcheck em `/up`.

## Decisões técnicas

- **Reconstrução sobre o esqueleto do Laravel 13** em vez de atualizar versão a versão a partir do Laravel 10: o app original tinha pouco código de domínio, e o esqueleto novo (`bootstrap/app.php`, sem Kernels) elimina boilerplate.
- **Migrations consolidadas.** O projeto não tem dados em produção, então as migrations antigas de idas e vindas (fornecedores, produtos, unidades, filiais) foram descartadas. Essas tabelas voltam redesenhadas — com `tenant_id`, valores em centavos e restrições no banco — nas features 4 a 6.
- **Enum string em vez de inteiro posicional** para o motivo do contato: o valor gravado é legível no banco e não muda se a ordem das opções mudar.
- **Modo estrito do Eloquent fora de produção** (`Model::shouldBeStrict`): lazy loading e atributos desconhecidos falham cedo no desenvolvimento e nos testes.
- **Código e banco em inglês, interface em português.** Rotas públicas mantêm os caminhos em português (`/sobre-nos`, `/contato`).

## Licença

MIT.
