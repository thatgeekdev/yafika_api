# 09 — Pagamentos, comissões, reembolsos e liquidações

## 1. Estado actual do conhecimento

Foram considerados M-Pesa, e-Mola e cartão bancário. Não foi confirmado nesta documentação qual operador/provedor, produto de API, contrato comercial, ambiente sandbox, modelo de cobrança ou capacidade de split/settlement. Portanto, os nomes dos métodos representam intenção, não integração concluída.

Foi também referido que o entregador deverá receber depois de concluir a entrega. A regra, calendário, cálculo e mecanismo de pagamento permanecem por especificar.

## 2. Separar conceitos financeiros

- **Total do cliente:** valor total devido para o pedido segundo a cotação aceite.
- **Pagamento:** dinheiro recebido/confirmado pelo provedor.
- **Comissão da plataforma:** valor devido à Yafika conforme uma política aprovada.
- **Valor do parceiro:** montante devido ao estabelecimento após deduções aplicáveis.
- **Remuneração da entrega:** valor devido ao entregador.
- **Reembolso:** devolução total/parcial de montante previamente recebido.
- **Liquidação:** transferência financeira para parceiro/entregador.
- **Reconciliação:** comparação entre os registos internos e os movimentos do provedor/banco.

Não inferir que pagamento do cliente, comissão, remuneração e liquidação ocorrem simultaneamente.

## 3. Comissão da Yafika — decisão pendente

Questões a responder:

1. A comissão incide sobre valor dos produtos, taxa de entrega ou total?
2. Quem suporta a comissão: parceiro, cliente ou ambos?
3. É percentual, fixa, por categoria, por parceiro, por campanha ou combinada?
4. Há valor mínimo/máximo?
5. Quando entra em vigor e como tratar pedidos já confirmados?
6. Há impostos ou taxas do gateway a deduzir antes/depois?
7. Quem pode alterar a política e quem aprova?

**Proposta técnica:** guardar regras versionadas com vigência; congelar no pedido os valores/versão efectivamente aplicados. Nunca recalcular pedidos históricos com a regra actual.

## 4. Tarifas de entrega — decisão pendente

Questões:

- distância rodoviária, geográfica ou zonas predefinidas?
- preço base, preço por km, escalões, mínimo, máximo?
- peso/volume, tipo de veículo, horário, urgência ou zona remota alteram preço?
- existe taxa de serviço separada?
- que fornecedor calcula a rota e como tratar indisponibilidade?
- quem paga e como apresentar a composição ao cliente?
- qual a validade da cotação?

**Proposta técnica:** serviço independente `DeliveryPricing/QuoteService`, com regras configuráveis, versão e data de vigência. Guardar distância, origem/destino, fonte da rota, componentes e total cotado. O cálculo deve ser repetível e testado.

## 5. Pagamento: estados e fluxo técnico

1. API recebe pedido de pagamento autenticado e com idempotency key.
2. Backend valida pedido, moeda, montante e elegibilidade.
3. Backend cria `payment_attempt` e chama o adaptador do provedor.
4. Cliente completa o passo do provedor, quando aplicável.
5. O provedor envia callback/webhook ou o backend consulta o estado.
6. Backend valida autenticidade, ID externo, referência interna, montante, moeda e estado.
7. Evento fica registado de forma idempotente; actualização é transaccional.
8. Sistema actualiza pagamento e desencadeia o próximo passo do pedido segundo a política aprovada.
9. Reconciliação periódica procura transacções em estado incerto ou divergente.

O redirect do cliente é apenas informação de navegação; não é prova de pagamento.

## 6. M-Pesa, e-Mola e cartões

Para cada método, obter e confirmar:

- entidade/provedor exacto e documentação oficial;
- contrato, credenciais sandbox e produção;
- autenticação e assinatura de requests/respostas;
- modelo síncrono/assíncrono e callbacks;
- formato de referência e unicidade;
- consulta de estado e reembolso;
- limites, taxas, reconciliação e liquidação;
- requisitos de segurança e dados que podem ser armazenados.

Não inventar endpoints, payloads, headers, credenciais ou comportamento dos operadores. Implementar adaptadores e testes com sandbox oficial.

## 7. Cancelamentos e reembolsos — decisão pendente

Definir quem pode cancelar e em que fases: antes de pagamento, após pagamento, após aceitação, durante preparação, após recolha e após entrega. Definir reembolso total/parcial, taxas não reembolsáveis, prazo, tratamento de falha, pedido rejeitado, indisponibilidade e disputa. Cada reembolso deve referenciar pagamento original e ter estado próprio.

## 8. Liquidações a parceiros e entregadores — decisão pendente

Definir periodicidade, valores mínimos, retenções, custos, conta/carteira de destino, aprovação, tratamento de falhas, comprovativos, reconciliação e suporte. Para o entregador foi mencionada remuneração após conclusão da entrega, mas não se deve assumir que transferência é instantânea nem automatizada.

### 8.1. Comissões a receber (pagamento directo) — implementado

No pagamento directo a loja recebe o valor dos produtos do cliente. A Yafika cobra-lhe a comissão gravada em cada pedido concluído (e não anulado). O saldo de cada loja é a comissão devida menos os recebimentos registados (`commission_payments`, só de acrescentar, com estornos). Os pedidos directos continuam fora das liquidações semanais. Ver `22_DEPLOY_PRODUCAO.md`, secção 8.1.

## 9. Ledger e reconciliação — proposta

Para evitar que um campo `balance` seja a única verdade, avaliar um ledger de lançamentos imutáveis com referência à origem, moeda, montante, tipo de movimento, actor e estado. Uma liquidação pode agrupar vários movimentos. Alterações correctivas devem ser feitas por movimentos compensatórios, mantendo a trilha original.

O desenho contabilístico final deve ser validado por profissional competente. O agente de código deve implementar integridade técnica, não inventar política contabilística.

## 10. Testes obrigatórios

- callback repetido;
- callback com assinatura inválida;
- montante/moeda divergente;
- callback fora de ordem;
- timeout com estado incerto;
- pagamento aprovado depois de pedido cancelado;
- reembolso duplicado;
- reembolso superior ao montante elegível;
- falha de liquidação;
- reconciliação com transacção ausente/divergente;
- retry do cliente com mesma idempotency key.
