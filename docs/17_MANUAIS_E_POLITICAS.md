# 17 — Manuais e políticas (rascunho para o piloto)

> Estado: **rascunho**. Os textos legais (secção 5) têm de ser revistos por um jurista antes do lançamento. Os procedimentos descrevem o que a API faz hoje; quando os painéis (Filament) existirem, cada passo passa a ser um botão, mas as regras são as mesmas. Todos os passos da equipa ficam na auditoria com o nome de quem os fez.

## 1. Quem pode fazer o quê

| Papel | Pode |
|---|---|
| `operador` | Ver o monitor de pedidos, cancelar pedidos, reatribuir ou marcar entregas como falhadas, oferecer entregas, desbloquear códigos, registar entrega de numerário, tratar pedidos de ajuda, ocultar comentários. |
| `admin` | Tudo o que o operador faz, mais: reembolsos, liquidações, configurações da plataforma, aprovação de entregadores. |

## 2. Procedimentos da operação

### 2.1 Pagamento preso

Sintoma: o cliente diz que pagou mas o pedido continua "à espera de pagamento".

1. Abrir o pedido no monitor (`GET /admin/orders/{id}`) e ver o estado do pagamento e as tentativas.
2. Se a tentativa está `pending` há menos de `order.payment_timeout_minutes`, esperar: o fornecedor ainda pode confirmar.
3. Se passou o prazo, o pedido expira sozinho e o cliente é avisado ("pagamento não concluído"). O cliente pode tentar de novo.
4. Se o cliente mostra comprovativo de que o dinheiro saiu: **não** se marca como pago à mão. Pedir ao fornecedor o estado da transacção e, se confirmou o pagamento, o evento é reprocessado pelo webhook (é idempotente: nunca cobra nem conclui duas vezes).
5. Se o pagamento chegou depois de o pedido expirar ou ser cancelado, o pedido não reabre: fazer o reembolso (2.3).
6. Anotar o caso num pedido de ajuda (nota interna) com a referência do fornecedor.

### 2.2 Entregador sem resposta

- **Oferta sem resposta:** a oferta expira em `delivery.offer_ttl_seconds` e a entrega volta à fila. Oferecer a outro entregador em linha (`GET /admin/couriers/online?delivery_id=` ordena por distância).
- **Aceitou mas não aparece na loja:** ligar ao entregador. Sem resposta em poucos minutos: `POST /admin/deliveries/{id}/reassign` com o motivo (e, se já souber quem, `courier_id`). Só é possível antes de o pedido ser levantado.
- **Levantou o pedido e desapareceu:** tentar contacto; se não for possível, `POST /admin/deliveries/{id}/mark-failed` com o motivo, e decidir com o cliente (novo pedido sem custo, ou cancelamento com reembolso: 2.3). Registar o caso na ficha do entregador.
- **Código de entrega bloqueado** (5 tentativas erradas): confirmar a identidade do cliente por telefone e `POST /admin/deliveries/{id}/unlock-code`.

### 2.3 Reembolso

1. Confirmar o motivo (pedido não entregue, item em falta, cobrança em duplicado).
2. Pedido ainda em curso: `POST /admin/orders/{id}/cancel` com o motivo. Um administrador pode pedir `refund: true` e o reembolso total sai no mesmo passo; um operador cancela e o reembolso fica "pendente" para a administração.
3. Pedido já concluído ou reembolso parcial: administração, `POST /admin/payments/{id}/refunds` com valor, motivo e chave de idempotência. O razão financeiro recebe lançamentos compensatórios; nada é apagado.
4. Pagamento em numerário: não há reembolso electrónico; combinar a devolução com o cliente e registá-la numa nota interna.
5. Avisar o cliente do que foi feito (resposta do pedido de ajuda).

### 2.4 Numerário e liquidação do entregador

- O entregador que cobra em numerário fica a dever esse valor. Acima do limite (`delivery.cash_limit_minor`) deixa de receber entregas em numerário.
- A entrega do dinheiro regista-se em `POST /admin/couriers/{id}/cash-remittances`. Um engano corrige-se com `.../reverse`, nunca apagando.
- A liquidação semanal desconta o numerário que ainda tem do que lhe é devido.

### 2.5 Rotina semanal (segunda-feira)

1. `POST /admin/settlements` para `store` e para `courier` com `week_start` da semana anterior.
2. Exportar o CSV (`GET /admin/settlements/{id}/export`), fazer as transferências e `POST .../paid` com a referência.
3. Rever os pedidos de ajuda abertos e os comentários com queixas.

## 3. Manual do parceiro (loja)

- **Pedido novo:** chega um alerta. Aceitar (com o tempo de preparação) ou recusar (com motivo) logo que possível; sem resposta o pedido expira e o cliente é avisado.
- **Passos:** aceite → a preparar → pronto. Marcar "pronto" só quando o pedido pode ser levantado: o entregador não consegue levantar antes disso.
- **Esgotado ou fechado:** pausar os pedidos; nunca aceitar o que não consegue fazer.
- **Dinheiro:** a Yafika retém a comissão acordada e liquida-lhe o restante por semana. O extracto de cada semana e as vendas por dia estão nos relatórios.
- **Problemas:** falar com a equipa da Yafika; os pedidos de ajuda dos clientes são tratados por ela.

## 4. Manual do entregador

- **Antes de começar:** estar aprovado (documentos e foto validados). Ligar a localização e pôr-se "online".
- **Oferta:** aparece sem morada nem telefone do cliente; tem poucos segundos para aceitar. Depois de aceitar, vê a loja e o destino.
- **Passos:** cheguei à loja → recolhi o pedido → cheguei ao cliente. Só se pode recolher quando a loja marcou "pronto".
- **Entrega:** pedir ao cliente o **código de 4 dígitos** que ele vê na app. Cinco códigos errados bloqueiam a entrega; a equipa desbloqueia. Nunca entregar sem o código.
- **Não consegui entregar:** "falhou" com o motivo (cliente ausente, morada errada, recusou).
- **Numerário:** o dinheiro cobrado é da Yafika até o entregar à equipa; o saldo em mãos aparece na app e há um limite.
- **Ganhos:** por dia e por semana na app; a liquidação é semanal.

## 5. Políticas (rascunho legal, a rever por jurista)

### 5.1 Política de privacidade — pontos a cobrir

- **Dados que recolhemos:** nome, telefone, moradas e pontos de referência, localização do entregador durante o trabalho, histórico de pedidos e pagamentos (não guardamos dados de cartão nem PIN), notificações.
- **Para quê:** processar e entregar pedidos, pagar quem trabalha, suporte, prevenir fraude, melhorar o serviço.
- **Quem vê o quê:** a loja vê o primeiro nome e o conteúdo do pedido; o entregador só vê a morada e o telefone depois de aceitar a entrega e só enquanto ela está em curso; a equipa vê o necessário para suporte, com registo de acessos.
- **Conservação:** posições do entregador são apagadas ao fim de 30 dias; registos financeiros guardam-se pelo prazo legal.
- **Direitos do utilizador:** acesso, correcção e eliminação da conta (sujeita ao que a lei obriga a conservar). Contacto: a definir.
- **Fornecedores:** pagamentos, SMS e mapas, quando escolhidos, serão listados.

### 5.2 Termos de utilização — pontos a cobrir

- Quem pode usar o serviço (maiores de 18 anos), conta e telefone verificado.
- A Yafika é intermediária entre cliente, loja e entregador; a loja responde pela qualidade do que prepara.
- Preços, taxa de entrega e total mostrados antes de confirmar; o preço final é o do pedido.
- Cancelamentos e reembolsos: o que está em 2.3 e o que o jurista fixar; valores comerciais são definidos pela administração, não pela app.
- Código de entrega: quem o dá a outra pessoa responde pela entrega.
- Conduta: abuso, fraude ou falsas queixas levam à suspensão.
- Lei aplicável e foro: Moçambique, a confirmar.

### 5.3 O que falta decidir (valores e fornecedores)

Comissão por parceiro, tarifas de entrega, prazos de cancelamento, limite de numerário, fornecedor de pagamentos (M-Pesa e outros), de SMS, de mapas e de alojamento. Enquanto não estiverem decididos, ficam como configuração e nunca como constante no código.
