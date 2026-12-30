# 03 — Fluxos principais e estados

> Os fluxos abaixo consolidam a intenção de produto. Os estados exactos devem ser reconciliados com a aplicação existente e aprovados antes de serem usados como contrato definitivo.

## 1. Fluxo de alto nível

```mermaid
flowchart TD
  A[Cliente explora parceiros e catálogo] --> B[Selecciona itens e endereço]
  B --> C[Backend valida disponibilidade e calcula cotação]
  C --> D{Cliente confirma?}
  D -- Não --> E[Descarta/edita carrinho]
  D -- Sim --> F[Cria pedido pendente]
  F --> G[Processo de pagamento]
  G --> H{Pagamento confirmado?}
  H -- Não --> I[Pagamento pendente/falhado/expirado]
  H -- Sim --> J[Parceiro recebe pedido]
  J --> K{Parceiro aceita?}
  K -- Não --> L[Fluxo de rejeição/cancelamento e eventual reembolso]
  K -- Sim --> M[Preparação]
  M --> N[Pedido pronto para recolha]
  N --> O[Atribuição/aceitação do entregador]
  O --> P[Recolha]
  P --> Q[Em trânsito]
  Q --> R[Confirmação de entrega]
  R --> S[Pedido concluído e registos financeiros]
```

O diagrama é conceptual. A ordem de autorização de pagamento e aceitação do parceiro depende da decisão sobre pré-autorização, captura, pagamento antecipado ou outro fluxo.

## 2. Fluxo de pedido

1. Flutter envia IDs dos produtos/variantes, quantidades, endereço seleccionado e chave de idempotência. Não envia total como valor confiável.
2. Backend volta a ler preços, disponibilidade, regras e endereço; calcula subtotal, descontos aprovados, taxa de entrega, comissão e total segundo regras activas.
3. Backend devolve uma cotação com validade/versão. A cotação deve expirar ou ser recalculada quando preço, stock ou distância mudarem.
4. Na confirmação, backend valida novamente a cotação e disponibilidade e cria o pedido dentro de uma transacção.
5. O sistema inicia a etapa de pagamento e/ou encaminha o pedido ao parceiro, segundo a política aprovada.
6. Cada transição é validada no servidor e registada no histórico.

## 3. Separar três máquinas de estado

### Estado do pedido — proposta

`pending_partner`, `accepted`, `rejected`, `preparing`, `ready_for_pickup`, `completed`, `cancelled`.

Estados adicionais como `payment_pending`, `on_hold` ou `partially_fulfilled` só devem existir se o fluxo real exigir. O estado de pagamento não deve ser misturado com o do pedido.

### Estado do pagamento — proposta

`created`, `pending`, `authorized`, `paid`, `failed`, `expired`, `cancelled`, `partially_refunded`, `refunded`, `under_review`.

A lista final depende do gateway e do tipo de cobrança. Um callback tardio pode alterar a situação financeira, mas não deve reabrir automaticamente um pedido já cancelado; deve desencadear o fluxo de reconciliação definido.

### Estado da entrega — proposta

`unassigned`, `offered`, `assigned`, `accepted`, `at_pickup`, `picked_up`, `in_transit`, `delivered`, `failed`, `cancelled`, `returned`.

Nem todos estes estados são obrigatórios no MVP. Não permitir transições arbitrárias nem actualizações feitas pelo actor errado.

## 4. Transições e autoridade

| Evento | Actor típico | Pré-condições | Resultado esperado |
|---|---|---|---|
| Criar pedido | Cliente | Conta activa, cotação válida, itens disponíveis | Pedido persistido sem duplicação |
| Aceitar pedido | Parceiro associado | Pedido elegível e ainda não terminal | Estado actualizado e histórico criado |
| Rejeitar pedido | Parceiro associado | Pedido elegível | Iniciar cancelamento/reembolso conforme política |
| Marcar pronto | Parceiro associado | Pedido aceite e preparação concluída | Pronto para recolha |
| Atribuir entregador | Operações/sistema | Pedido pronto ou elegível | Entrega atribuída de forma exclusiva |
| Aceitar tarefa | Entregador atribuído/oferecido | Oferta ainda válida | Entrega aceite |
| Confirmar recolha | Entregador atribuído | Pedido pronto e identidade da tarefa válida | Recolhido |
| Confirmar entrega | Entregador atribuído/operador autorizado | Código/prova válidos e tentativas dentro do limite | Entrega concluída |
| Cancelar | Actor autorizado | Estado dentro da janela permitida | Cancelamento e acção financeira apropriada |

## 5. Concorrência e idempotência

- Dois pedidos não podem consumir a mesma última unidade em stock.
- Um pedido não pode receber duas atribuições activas incompatíveis.
- O cliente pode repetir a chamada devido à rede; o servidor deve responder ao mesmo resultado lógico pela chave de idempotência.
- O mesmo webhook de pagamento pode ser recebido várias vezes; os efeitos devem ser aplicados uma única vez.
- Usar transacções, locks apropriados ou actualizações condicionais, e restrições únicas na BD.
- Testar condições de corrida com testes de integração. Uma validação `if` antes de `save()` sem protecção concorrente não é suficiente para stock/atribuição.

## 6. Falhas e recuperação

Documentar para cada etapa o que acontece quando: gateway não responde; parceiro não responde; entregador rejeita; entregador fica offline; endereço é inválido; cliente cancela; rede cai após pagamento; callback chega atrasado; pedido é entregue mas a aplicação não recebe confirmação. Preferir processos recuperáveis, reconciliação e acções auditáveis em vez de apagar registos.
