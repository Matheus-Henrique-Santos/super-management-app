# Roadmap — Super Gestão

SaaS multi-tenant de compras e estoque para pequenas empresas. Cada item é entregue com testes e com o CI verde.

- [x] 1. **Modernização** — Laravel 13 + PHP 8.3, PostgreSQL, Pest, Pint, Larastan nível 6, CI no GitHub Actions; site institucional e formulário de contato reescritos (Form Request, enum de motivo, rate limit); código morto e rotas de teste removidos
- [x] 2. **Multi-tenancy** — banco único com `tenant_id` + global scope; cadastro de empresa + dono numa transação; login/logout próprios
- [x] 3. **Papéis e convites** — owner/manager/operator por empresa, convite por link assinado e expirável, Policies
- [x] 4. **Fornecedores** — CRUD Livewire, CNPJ validado (dígitos verificadores, formato numérico e alfanumérico), único por empresa
- [x] 5. **Produtos e unidades** — SKU por empresa, preço em centavos, estoque mínimo/máximo, dimensões, custo e prazo por fornecedor
- [ ] 6. **Filiais e razão de estoque** — movimentos imutáveis (entrada/saída/ajuste/transferência), saldo com lock, sem estoque negativo
- [ ] 7. **Pedidos de compra** — máquina de estados, recebimento parcial idempotente gerando movimentos de estoque
- [ ] 8. **Reposição** — sugestões abaixo do mínimo, comando agendado, alerta aos gestores, pedido rascunho
- [ ] 9. **Importação CSV** — produtos importados em fila (`Bus::batch`), erro por linha e relatório
- [ ] 10. **Auditoria e dashboard** — log de atividades; valor do estoque, itens críticos, pedidos abertos
- [ ] 11. **API REST v1** — Sanctum com abilities, escopo do tenant, especificação OpenAPI
- [ ] 12. **Docker Compose e README final** — ambiente local em um comando, visão de arquitetura
