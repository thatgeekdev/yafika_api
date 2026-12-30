# 02 — Actores, perfis e controlo de acesso

## 1. Actores identificados

| Actor | Objectivo | Ámbito de acesso esperado |
|---|---|---|
| Cliente (`customer`) | Comprar/solicitar e acompanhar pedidos | Os seus dados, endereços, carrinho/pedidos, pagamentos e avaliações permitidas |
| Parceiro (`partner`) | Gerir actividade comercial e pedidos | Apenas o(s) estabelecimento(s) a que pertence e os respectivos dados |
| Entregador (`driver`) | Executar tarefas de entrega | O seu perfil, disponibilidade e entregas que lhe foram legitimamente atribuídas |
| Administrador (`admin`) | Gerir operações dentro das permissões atribuídas | Recursos e acções definidos pela matriz administrativa |
| Operações/logística | Coordenar pedidos e entregas | Permissões operacionais específicas, sem acesso financeiro total por defeito |
| Super-administrador (`super-admin`) | Administração técnica excepcional | Acesso privilegiado controlado, auditado e limitado a poucas contas |

**Nota:** `customer`, `partner`, `driver`, `admin` e `super-admin` são nomes de papéis discutidos. A forma final de representar operações/logística continua pendente. O utilizador pode precisar de mais do que um papel; não assumir que uma conta só pode ter um papel. Descobrir primeiro a interface actual e os requisitos de negócio.

## 2. Proposta de permissões granulares

Permissões devem descrever acções, não ser apenas nomes genéricos. Exemplos para avaliar:

- `users.view`, `users.update`, `users.suspend`, `users.manage_roles`;
- `partners.view`, `partners.approve`, `partners.update`, `partners.suspend`;
- `catalog.view`, `catalog.create`, `catalog.update`, `catalog.publish`;
- `orders.view_own`, `orders.view_assigned`, `orders.view_all`, `orders.accept`, `orders.reject`, `orders.cancel`;
- `deliveries.view_assigned`, `deliveries.assign`, `deliveries.reassign`, `deliveries.update_status`;
- `payments.view`, `payments.reconcile`, `refunds.create`, `settlements.approve`;
- `pricing.view`, `pricing.manage`;
- `reports.view`, `audit_logs.view`, `settings.manage`.

A lista é ilustrativa. O agente deve derivar as permissões reais das funcionalidades encontradas e das decisões aprovadas. Não criar permissões sem uma acção que as utilize.

## 3. Matriz preliminar de acesso

| Recurso/acção | Cliente | Parceiro | Entregador | Operações | Admin |
|---|---|---|---|---|---|
| Ver/editar o próprio perfil | Sim | Sim | Sim | Sim | Sim |
| Ver catálogo público | Sim | Sim | Conforme UI | Sim | Sim |
| Gerir catálogo próprio | Não | Sim, apenas próprio | Não | Conforme atribuição | Com permissão |
| Criar pedido | Sim | Não, salvo fluxo específico | Não | Não | Excepcional |
| Ver pedido | Apenas próprio | Apenas associado ao parceiro | Apenas atribuído, dados mínimos | Conforme zona/função | Com permissão |
| Aceitar/preparar pedido | Não | Sim, dentro do âmbito | Não | Não | Com permissão |
| Executar entrega | Não | Não | Apenas atribuída | Supervisionar | Com permissão |
| Atribuir entregador | Não | Não, salvo decisão | Não | Sim, se autorizado | Com permissão |
| Consultar pagamentos | Apenas os próprios estados/recibos | Apenas os dados financeiros próprios autorizados | Apenas remuneração própria autorizada | Operações mínimas | Com permissão específica |
| Aprovar liquidações/reembolsos | Não | Não | Não | Conforme segregação | Permissão específica e auditada |
| Gerir papéis | Não | Não | Não | Não | Apenas administrador autorizado |

## 4. Regras de autorização obrigatórias

- Aplicar autorização no backend para cada recurso e acção; ocultar botões no Flutter não é controlo de segurança.
- Usar Policies/Gates para verificar propriedade e âmbito do recurso (ex.: `order.partner_id` pertence ao parceiro autenticado).
- Evitar IDOR: nunca permitir acesso a um pedido apenas porque o utilizador conhece o ID.
- Operadores de suporte devem ver apenas os dados necessários para a tarefa.
- Separar funções incompatíveis: quem configura regras de comissões não deve aprovar sozinho todos os pagamentos/liquidações sem controlo adequado.
- Registar alterações de papéis, permissões, estados de aprovação e acções financeiras em auditoria.
- Não aceitar `role`, `is_admin`, `permissions` ou `partner_id` do cliente como autoridade no registo.

## 5. Modelo de associação recomendado — proposta

Se parceiros tiverem mais de um colaborador, considerar uma entidade de associação entre utilizadores e organizações/parceiros (`partner_memberships`) com papel local, estado e permissões. Não duplicar uma conta de utilizador por estabelecimento sem necessidade. Se a operação só permitir um utilizador por parceiro no MVP, documentar essa restrição e garantir que o modelo pode evoluir.
