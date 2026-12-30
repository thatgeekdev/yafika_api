# 06 — Modelo lógico de dados

> Não é um ficheiro de migrations nem uma declaração do esquema actual. É um mapa de entidades para orientar a auditoria e o desenho. O agente deve comparar com migrations/modelos reais, reutilizar o que existe e propor alterações incrementais.

## 1. Princípios de modelação

- Normalizar dados de referência e manter snapshots nos documentos transaccionais.
- Usar chaves estrangeiras e restrições únicas; definir `onDelete` deliberadamente.
- Não apagar utilizadores/organizações que tenham histórico financeiro ou operacional; preferir desactivação/anonymização controlada.
- Definir claramente quem é dono de cada registo e aplicar autorização de âmbito.
- Separar pedido, pagamento, entrega, comissão e liquidação.
- Guardar moeda (`currency_code`) em todos os montantes financeiros relevantes.
- Usar precisão monetária consistente. Recomenda-se unidade monetária menor inteira ou `DECIMAL` exacto; nunca `FLOAT`/`DOUBLE` para dinheiro. Confirmar regras de arredondamento e moeda antes de implementar.
- Guardar timestamps em UTC; converter para `Africa/Maputo` na apresentação.
- Definir estratégia de identificadores públicos não sequenciais quando expor IDs possa facilitar enumeração.

## 2. Entidades candidatas

### Identidade e acesso

- `users`: credenciais, nome, email/telefone, estado, timestamps.
- `personal_access_tokens`: gerida pelo Sanctum se usado.
- tabelas Spatie (`roles`, `permissions`, pivots): geridas pelo pacote.
- `user_profiles` ou campos adicionais em `users`: apenas conforme os dados reais da UI.
- `user_devices`/`device_tokens`: tokens push e identificação de dispositivo, se notificações forem aprovadas.

### Parceiros e operação comercial

- `partners` ou `businesses`: entidade comercial, estado, contactos e dados públicos.
- `partner_locations`/`branches`: locais de operação, se existirem filiais.
- `partner_memberships`: associação de utilizadores a parceiro, com papel e estado, se vários colaboradores forem suportados.
- `partner_approvals`/`verification_records`: estado de onboarding e evidências, com dados sensíveis minimizados.

### Catálogo

- `categories`;
- `products` ou `services`;
- `product_variants`/`options`, se a UI permitir;
- `product_media`;
- `availability` ou `inventory_items`;
- `price_history`/versões de preço, se necessário.

Não criar todas as tabelas automaticamente. Para o MVP pode bastar um catálogo mais simples. Confirmar se a Yafika vende produtos, serviços ou ambos.

### Cliente e localização

- `customer_addresses`: endereço, coordenadas quando necessárias, instruções e rótulo.
- `service_zones`: áreas cobertas, se forem usadas zonas.
- `delivery_quotes`: origem/destino, distância estimada, fornecedor/método de rota, versão da regra, decomposição de preço, expiração e moeda.

Coordenadas e endereços são dados pessoais/localização; restringir acesso e retenção.

### Pedidos

- `orders`: número público, cliente, parceiro/local, endereço snapshot, estado, totais, moeda, cotação/regra aplicada, timestamps.
- `order_items`: produto/variante, descrição snapshot, preço unitário snapshot, quantidade, descontos/taxas aplicados.
- `order_status_history`: estado anterior/novo, actor, motivo, timestamp.
- `order_idempotency_keys` ou mecanismo equivalente, se não for coberto por armazenamento robusto da chave.

**PENDENTE:** permitir uma encomenda de um parceiro ou um carrinho com vários parceiros. Proposta para MVP: um parceiro por pedido, para simplificar preparação, entrega, cancelamento e liquidação. Não assumir sem confirmação.

### Entregas

- `deliveries`: pedido, estado, parceiro/local de recolha, endereço de entrega snapshot, entregador atribuído, timestamps.
- `delivery_assignments`/`delivery_offers`: histórico de ofertas, recusas e reatribuições.
- `delivery_status_history`;
- `delivery_proofs`: tipo de prova, referência segura e metadados mínimos.

Não guardar localização GPS contínua por defeito. Se for aprovada, especificar propósito, granularidade, retenção, consentimento e acesso.

### Pagamentos e finanças

- `payment_attempts`: tentativa, método/provedor, referência interna, estado, expiração, idempotency key.
- `payment_transactions`: referência externa, montante, moeda, estado verificado e timestamps.
- `payment_webhook_events`: identificador externo único, payload minimizado/seguro, resultado de verificação e processamento.
- `refunds`: montante, motivo, estado, referência ao pagamento.
- `commission_policies`: regra versionada e vigência, após decisão.
- `order_financial_snapshots`: montantes e regra aplicada no momento da compra.
- `ledger_accounts`/`ledger_entries`: proposta para movimentos financeiros auditáveis e reconciliação.
- `settlements`/`payouts`: liquidações a parceiros/entregadores e respectivos estados.

Não criar um campo `balance` como única fonte de verdade sem ledger e reconciliação. Se for usada uma projecção de saldo, deve poder ser recalculada a partir dos movimentos.

### Auditoria, suporte e notificações

- `audit_logs`: actor, evento, subject, timestamp, IP/user-agent quando apropriado, metadados allowlisted.
- `notifications` (Laravel) e preferências de notificação;
- `support_tickets`/`support_events`, apenas se o produto incluir suporte in-app.
- `ratings`/`reviews`, apenas após aprovação do fluxo e política de moderação.

## 3. Relações conceptuais relevantes

- Um cliente pode ter muitos endereços e muitos pedidos.
- Um parceiro pode ter muitos locais, produtos e pedidos; depende do modelo de filial.
- Um pedido tem um ou vários itens e deve preservar snapshots de preço/descrição.
- Um pedido pode ter uma ou mais tentativas de pagamento, mas uma política deve determinar quais podem ser consideradas pagas.
- Um pedido pode gerar uma entrega ou, se for multi-vendor/partilhado, várias. A decisão de domínio determina o desenho.
- Uma entrega pode ter várias ofertas/atribuições ao longo do tempo, mas apenas uma atribuição activa válida por momento.
- Um pagamento pode gerar zero ou mais reembolsos, respeitando o total capturado e os limites do provedor.
- Comissões e liquidações referenciam os valores snapshot e não devem recalcular o passado.

## 4. Índices e restrições a avaliar

- índice por estado e `created_at` em pedidos/entregas;
- índice por cliente e data;
- índice por parceiro e estado/data;
- índice por entregador e estado/data;
- unique para referência do provedor + provedor;
- unique para webhook ID do provedor;
- unique para chave de idempotência dentro do âmbito definido;
- unique para email/telefone apenas após decidir normalização e política de contas;
- FK e restrições para evitar valores negativos inválidos;
- prevenção de duas entregas activas concorrentes para o mesmo pedido, conforme suporte do motor de BD.

## 5. Migrações e evolução

- Criar migration nova e reversível sempre que possível.
- Para tabelas grandes, avaliar migrações online/sem lock longo.
- Fazer backup antes de alterações de risco e testar restauração.
- Não renomear/remover colunas utilizadas pelo Flutter sem compatibilidade transitória ou versão de API.
- Backfill de dados em batches, com monitorização e estratégia de rollback.
- Testar migrations num clone de dados sintéticos representativos; nunca usar dados pessoais reais sem autorização e protecção.

## 6. Questões que o agente deve resolver durante a auditoria

1. Existe já uma base de dados ou migrations? Qual o motor e versão?
2. Há tabelas que cobrem utilizadores, parceiros, produtos, pedidos, entregas ou pagamentos?
3. Que nomes/IDs o Flutter espera actualmente?
4. O modelo actual permite vários papéis por utilizador ou vários utilizadores por parceiro?
5. O catálogo representa produtos, serviços ou ambos?
6. A unidade de negócio é um pedido por parceiro ou um pedido multi-parceiro?
7. Há dados históricos a preservar? Há risco de breaking change?
