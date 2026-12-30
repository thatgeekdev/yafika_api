# 04 — Regras de negócio e invariantes

## 1. Regras de negócio que já se conseguem afirmar

1. A Yafika liga clientes, parceiros e entregadores num fluxo de pedidos e entregas. **[CONFIRMADO]**
2. O mercado inicial é a Beira. **[CONFIRMADO]**
3. A distância foi considerada como factor do custo de entrega. **[CONFIRMADO]**; a fórmula permanece **[PENDENTE]**.
4. Foram considerados M-Pesa, e-Mola e cartão como meios de pagamento. **[CONFIRMADO]** como intenção; fornecedores e integrações permanecem **[PENDENTE]**.
5. Foi considerado um código para confirmar a entrega. **[CONFIRMADO]** como conceito; regras de emissão, validade e verificação **[PENDENTE]**.
6. Foi referido que o entregador recebe depois da entrega. **[CONFIRMADO]** como intenção; cálculo, prazo, canal e reconciliação **[PENDENTE]**.
7. O backend deverá ser a fonte de verdade para validação, preço, permissões e estados. **[PROPOSTA TÉCNICA FORTE]**.

## 2. Invariantes que a implementação deve respeitar

- Não aceitar do cliente um preço final ou comissão como autoridade.
- Guardar um snapshot dos nomes, preços unitários, quantidades, descontos e impostos aplicados no momento da compra, para que alterações futuras no catálogo não reescrevam o passado.
- Não declarar uma transacção paga com base num redirect do browser ou resposta não autenticada da aplicação.
- Não aplicar duas vezes uma operação financeira por reenvio de pedido ou callback.
- Não alterar nem apagar silenciosamente registos financeiros confirmados; fazer reversões com referência ao lançamento original.
- Não permitir que um parceiro leia ou altere pedidos de outro parceiro.
- Não permitir que um entregador leia dados de clientes ou pedidos que não sejam necessários à entrega atribuída.
- Manter histórico de mudanças de estado para pedido, pagamento e entrega.
- Não permitir transições de estado inválidas ou feitas por actores não autorizados.
- Não expor códigos de entrega, tokens ou dados pessoais em logs.

## 3. Regras propostas para validar

### Preço e cotação

**[PROPOSTA]** Calcular o total no backend a partir de catálogo e regras activas; devolver uma cotação com linhas detalhadas e data de validade. Revalidar no momento de confirmar. Mostrar ao cliente os componentes do preço antes de este aceitar.

### Comissão

**[PROPOSTA]** Modelar políticas de comissão configuráveis, versionadas e com data de vigência. Guardar no pedido a versão e os valores aplicados, sem recalcular pedidos históricos quando a política muda. Não activar percentagens/valores até decisão do produto.

### Entrega

**[PROPOSTA]** Modelar regras por cidade/zona e método de cálculo substituível. Guardar distância estimada, origem/destino, fornecedor de rota, versão da regra e valor cotado. Não assumir que a linha recta equivale à distância rodoviária. Definir um fallback quando não houver rota.

### Cancelamentos/reembolsos

**[PROPOSTA]** Ter políticas por estado e actor; guardar motivo, actor, timestamp e consequência financeira. O backend deve controlar se existe reembolso total, parcial ou nenhum. A regra exacta está pendente.

### Disponibilidade e stock

**[PROPOSTA]** No MVP, poderá existir disponibilidade simples (disponível/indisponível) antes de adoptar inventário quantitativo. Se houver quantidade, reservar/baixar stock atomicamente e libertar reserva quando aplicável. A modalidade depende da operação dos parceiros.

### Entrega

**[PROPOSTA]** O código de confirmação deve ser imprevisível, limitado no tempo e tentativas, utilizável apenas para a entrega correcta e não reutilizável. Definir procedimento de excepção quando cliente não está disponível ou o código não pode ser usado.

## 4. Decisões comerciais: nunca inventar

Consultar `12_DECISION_REGISTER.md`. Em particular, não inventar comissão, tarifas, taxa mínima, preço por quilómetro, taxas de serviço, política de cancelamento, split de pagamento, prazos de liquidação, percentagem de reembolso, algoritmo de dispatch, políticas de stock ou metas comerciais.

## 5. Regras fiscais, legais e contratuais

**[PENDENTE]** Confirmar com profissionais competentes e fornecedores os requisitos aplicáveis em Moçambique para actividade comercial, pagamentos, facturação, protecção de dados, conservação de registos, onboarding de parceiros/entregadores e obrigações fiscais. O agente de código não deve apresentar suposições como aconselhamento jurídico ou contabilístico.
