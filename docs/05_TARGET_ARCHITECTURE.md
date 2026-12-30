# 05 — Arquitectura-alvo e decisões técnicas

## 1. Visão lógica

```mermaid
flowchart TB
  subgraph Clients[Clientes]
    Flutter[Aplicação Flutter]
    Admin[Portal administrativo/web - se existir ou for aprovado]
  end
  Flutter -->|HTTPS / JSON / Bearer token| API
  Admin -->|HTTPS / sessão ou estratégia aprovada| API
  subgraph Backend[Backend modular Laravel]
    API[API REST versionada]
    Auth[Autenticação e autorização]
    Catalog[Parceiros e catálogo]
    Orders[Pedidos e cotação]
    Dispatch[Entregas e despacho]
    Payments[Pagamentos e reconciliação]
    Finance[Comissões e liquidações]
    Audit[Auditoria e notificações]
    API --> Auth
    API --> Catalog
    API --> Orders
    API --> Dispatch
    API --> Payments
    API --> Finance
    API --> Audit
  end
  Auth --> DB[(Base de dados relacional)]
  Catalog --> DB
  Orders --> DB
  Dispatch --> DB
  Payments --> DB
  Finance --> DB
  Audit --> DB
  Payments --> Providers[Gateways de pagamento]
  Dispatch --> Maps[Mapas/rotas - fornecedor por decidir]
  Audit --> Notifications[Push / SMS / email - por decidir]
  Backend --> Queue[Filas/cache - quando necessário]
```

Este é um alvo lógico, não a descrição confirmada do repositório. Começar como **monólito modular** Laravel é a proposta mais simples: um deploy backend, módulos delimitados, uma base de dados relacional e integrações encapsuladas. Extrair serviços apenas quando escala, isolamento operacional ou requisitos de equipa o justificarem.

## 2. Camada móvel — Flutter

A aplicação móvel é responsável pela apresentação, captura de intenção e experiência do utilizador. Não é fonte de verdade para autenticação, permissões, preço, total, pagamento ou estado. Deve:

- consumir endpoints JSON por HTTPS;
- manter camada de API/repositórios separada da UI;
- lidar com carregamento, vazio, erro, timeout, retry e sessão expirada;
- guardar token com armazenamento seguro do sistema operativo;
- nunca incluir segredos de gateway no bundle da aplicação;
- suportar versões de API e erros de forma explícita;
- não considerar uma acção concluída até receber confirmação válida do backend.

**DESCOBRIR:** arquitectura Flutter existente (feature-first, clean architecture, Provider, Riverpod, Bloc, GetX ou outra), estado actual das dependências e padrão visual. Não substituir gestão de estado nem reestruturar tudo sem benefício demonstrável.

## 3. Backend Laravel

Módulos lógicos recomendados:

- Identity & Access: contas, autenticação, sessões/tokens, papéis e permissões.
- Partners: organizações, estabelecimentos, membros, estado de aprovação.
- Catalog: categorias, produtos/serviços, variantes, disponibilidade e preços.
- Customer: perfil, endereços e preferências.
- Orders: cotação, carrinho (se aplicável), pedido, itens e transições.
- Delivery: tarefas, atribuição, progresso, prova de entrega.
- Payments: tentativas, transacções, callbacks, reembolsos e reconciliação.
- Finance: comissões, ledger, liquidações e pagamentos a parceiros/entregadores.
- Notifications: preferências, dispositivos e envio de notificações.
- Operations: suporte, gestão, relatórios e auditoria.

A organização física pode usar pastas por domínio, mas respeitar o estilo actual se consistente. Evitar abstrações genéricas excessivas.

## 4. API e autenticação

- API REST JSON, com versão (`/api/v1`) se não existir convenção compatível.
- Sanctum para autenticação de tokens da aplicação móvel.
- Token associado a dispositivo e com expiração configurada; revogar no logout e permitir gestão de dispositivos conforme âmbito aprovado.
- Aplicar `auth:sanctum` e middleware de estado da conta nas rotas privadas.
- Rate limiting em login, registo, recuperação e endpoints de abuso potencial.
- Respostas consistentes, paginação e códigos HTTP correctos.
- Não usar CORS como substituto de autenticação/autorização. Aplicações Flutter nativas não são limitadas pelo CORS do browser; CORS torna-se relevante para clientes web.

## 5. Persistência

- Descobrir motor existente. Não trocar MariaDB/MySQL por PostgreSQL só por preferência.
- Se novo ambiente sem legado, PostgreSQL é uma opção recomendada; confirmar versões suportadas por Laravel e fornecedor de hosting.
- Usar migrations para alterações versionadas; nunca ajustar manualmente a produção sem registo e plano de reversão.
- Restrições FK/unique/check e índices adequados.
- Transacções para fluxos que alteram vários agregados financeiros/operacionais.
- Pagamentos/ledger e históricos com estratégia append-only ou registos imutáveis após finalização.

## 6. Integrações externas

Criar adaptadores por fornecedor (por exemplo, `PaymentGateway`), para que a lógica de negócio não dependa directamente do SDK de um único operador. A interface deve suportar criar pagamento, consultar estado, verificar webhook, solicitar reembolso quando suportado e mapear estados externos para estados internos. Implementar apenas depois de o fornecedor ser escolhido e a documentação/credenciais sandbox estarem disponíveis.

## 7. Versões Laravel — decisão relevante em Dezembro de 2026

A tabela oficial de suporte indica:

- Laravel 12: lançamento em 24-02-2025; correcções de bugs até 13-08-2026; correcções de segurança até 24-02-2027; PHP suportado 8.2–8.5.
- Laravel 13: lançamento em 17-03-2026; correcções de bugs até Q3 2027; correcções de segurança até 17-03-2028; PHP suportado 8.3–8.5.

Implicação: se o repositório já estiver em Laravel 12, planear uma migração testada para 13 com urgência proporcional ao calendário, depois de confirmar compatibilidade de pacotes e hosting. Se ainda não existe backend, avaliar iniciar em Laravel 13. Não forçar a migração em produção sem ambiente de staging, backup e testes. Referência: https://laravel.com/docs/releases

Sanctum continua adequado para autenticação móvel por tokens. Referência: https://laravel.com/docs/12.x/sanctum (usar docs da versão instalada). Spatie Laravel Permission tem uma matriz de compatibilidade por versão; verificar antes de escolher major: https://spatie.be/docs/laravel-permission/v8/prerequisites

## 8. Infraestrutura

**PENDENTE:** hosting gerido, região, sistema operativo, runtime PHP, banco de dados gerido, cache/queue, object storage, domínio, TLS, CDN, monitorização e política de backup. Escolher arquitectura proporcional ao MVP, com capacidade para crescer.
