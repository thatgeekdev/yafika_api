# 07 — Contrato de API REST

> Os endpoints são uma proposta de organização, não um contrato já implementado. O agente deve descobrir rotas e consumidores Flutter existentes e manter compatibilidade sempre que possível.

## 1. Convenções

- Base path recomendado: `/api/v1`.
- HTTPS obrigatório fora do ambiente local.
- JSON UTF-8; enviar `Accept: application/json`.
- Para operações privadas, `Authorization: Bearer <token>` obtido por Sanctum.
- Usar verbos HTTP e códigos adequados; paginação explícita.
- Validar tudo no servidor e devolver erros consistentes.
- Usar `Idempotency-Key` (ou nome documentado) em criação de pedido e início de pagamento.
- Não expor stack traces nem detalhes internos em produção.

## 2. Recursos/endpoints a avaliar

### Autenticação e conta (implementado nos commits 1.3–1.7)

Todas as rotas abaixo ficam sob `/api/v1`. O telefone aceita qualquer formato moçambicano comum (`84 123 4567`, `+258841234567`…) e é guardado em E.164.

| Método | Rota | Autenticação | Corpo | Resposta | Erros específicos |
|---|---|---|---|---|---|
| POST | `/auth/otp` | Pública, limite por IP | `phone`, `purpose` (`register` \| `reset_password`) | 202 `{phone (mascarado), expires_in, resend_in}` | 422 telefone já registado (só `register`); 429 `otp_cooldown`, `otp_limit_reached`, `too_many_requests` |
| POST | `/auth/register` | Pública | `name`, `phone`, `password`, `otp_code`, `device_name` | 201 `{token, token_type, expires_at, user}` | 422 `otp_invalid`, `validation_failed`; 429 `otp_too_many_attempts` |
| POST | `/auth/login` | Pública | `phone`, `password`, `device_name` | 200 `{token, token_type, expires_at, user}` | 401 `invalid_credentials`; 403 `account_suspended`; 429 `too_many_login_attempts` (6.ª falha) |
| POST | `/auth/password/reset` | Pública | `phone`, `otp_code`, `password` | 200 `{message}`; todos os tokens são revogados | 422 `otp_invalid` |
| POST | `/auth/logout` | Token | — | 204; revoga só este dispositivo | 401 |
| POST | `/auth/logout-all` | Token | — | 204; revoga todos os dispositivos | 401 |
| GET | `/me` | Token | — | 200 `UserResource` | 401; 403 `account_suspended` |
| PATCH | `/me` | Token | `name?`, `email?` (vazio remove) | 200 `UserResource` | 422 email já usado |
| POST | `/me/avatar` | Token | multipart `photo` (JPEG, PNG ou WebP, até 5 MB) | 200 `UserResource` com `avatar_url` | 422 `validation_failed` ou `invalid_image` |
| DELETE | `/me/avatar` | Token | — | 200 `UserResource` com `avatar_url: null` | — |

Regras:

- **Recuperação sem enumeração:** `POST /auth/otp` com `reset_password` responde 202 igual para números sem conta ou suspensos, sem enviar SMS.
- **Código OTP:** 6 dígitos, válido 5 minutos, 5 tentativas; cada novo código invalida o anterior; 60 s entre envios e 5 por hora por número.
- **Tokens:** um por dispositivo (`device_name`), validade de 30 dias (`SANCTUM_TOKEN_EXPIRATION`). Enviar como `Authorization: Bearer <token>`.
- **Contas suspensas:** recebem 403 `account_suspended` em qualquer rota autenticada; suspender pela aplicação revoga logo todos os tokens.
- **Contas pendentes** (entregadores à espera de aprovação) podem iniciar sessão e consultar `/me`.
- Toda a rota nova autenticada usa `['auth:sanctum', 'active']`; o teste `tests/Feature/Security/RouteProtectionTest.php` falha se uma rota ficar desprotegida.

`UserResource`:

```json
{
  "id": 12,
  "name": "Maria Joaquina",
  "phone": "+258841234567",
  "email": null,
  "status": "active",
  "roles": ["cliente"],
  "phone_verified_at": "2026-12-08T09:15:00+00:00",
  "created_at": "2026-12-08T09:15:00+00:00"
}
```

### Candidatura de entregador (implementado no commit 1.11)

| Método | Rota | Objectivo |
|---|---|---|
| POST | `/courier/onboarding` | Enviar a candidatura (`multipart/form-data`): `vehicle_type` (`mota`, `bicicleta`, `carro`), `plate` (obrigatória, excepto bicicleta), `document_photo` e `face_photo` (JPG ou PNG, até 5 MB). Máximo 10 envios por hora por conta |
| GET | `/courier/onboarding` | Estado da própria candidatura (`pending`, `approved`, `rejected` e motivo da rejeição); 404 se não existe |

- Os documentos ficam em disco privado e **nunca** são devolvidos pela API; a resposta só diz `documents_sent: true`.
- A candidatura não dá o papel `entregador`: este só é atribuído na aprovação pela equipa (commit 1.12). Entregador pendente ou rejeitado não recebe entregas.
- Segunda candidatura enquanto a primeira está pendente ou aprovada: 409 `onboarding_already_submitted`. Depois de rejeitada, pode reenviar.

### Lojas e menus (implementado no commit 2.7)

Públicos (sem sessão), com limite de 120 pedidos por minuto por IP.

| Método | Rota | Objectivo |
|---|---|---|
| GET | `/stores` | Lojas visíveis. Filtros: `category` (slug), `q` (nome), `open_now` (1 = abertas agora no fuso da cidade), `page`, `per_page` (máx. 50). `meta`: `page`, `per_page`, `total` |
| GET | `/stores/{id}` | Uma loja, com categorias e horário semanal |
| GET | `/stores/{id}/menu` | Secções, produtos, grupos de opções e opções |

- Só aparecem lojas **publicadas**, de parceiro **activo** e cidade **activa**. Qualquer outra responde 404 `not_found`, sem dizer porquê.
- A loja traz `is_open` (pelo horário), `is_paused` e `accepting_orders` (aberta e não pausada). Nunca traz dados do parceiro (comissão, NUIT) nem dos membros.
- No menu, produtos esgotados continuam com `is_available: false`; os apagados não aparecem. Produtos sem secção vêm primeiro, numa secção com `id` e `name` nulos.
- Preços em centavos inteiros (`price_minor`) com `currency`. O preço do menu é **indicativo**: o oficial é recalculado pelo servidor ao criar o pedido.

### Moradas do cliente (implementado nos commits 3.1 e 3.2)

Requer sessão. `GET /me/addresses`, `POST /me/addresses`, `GET|PATCH|DELETE /me/addresses/{id}`.

- Campos: `label`, `neighborhood`, `reference_point` (obrigatório: muitas ruas da Beira não têm nome nem número), `instructions`, `latitude`, `longitude`, `is_default`.
- O ponto no mapa tem de estar em Moçambique (422 caso contrário).
- Máximo de 10 moradas por cliente: a 11.ª responde `409 address_limit_reached`.
- A primeira morada é a predefinida; apagar a predefinida promove a mais recente das restantes.
- A morada de outro cliente responde `404`, como se não existisse.

### Outros recursos do cliente (propostos)

| Método | Rota proposta | Objectivo |
|---|---|---|
| GET | `/categories` | Categorias globais |

### Cotação (implementado no commit 3.6)

`POST /quotes` (requer sessão, 30 por minuto). Corpo: `store_id`, `address_id`, `items[]` com `product_id`, `quantity` (1–50) e `option_ids[]` opcional. A app **não envia preços**: todos os valores vêm do servidor.

Resposta `201`: `id` (ULID), `items[]` (nome, opções, `unit_price_minor`, `line_total_minor`), `items_subtotal_minor`, `delivery` (`distance_m`, `lines[]`, `adjustment`, `fee_minor`), `total_minor`, `currency`, `expires_at` e `is_expired`. A cotação vale 10 minutos (`DELIVERY_QUOTE_TTL_MINUTES`). A divisão entregador/plataforma nunca sai para o cliente.

`GET /quotes/{id}` devolve a cotação do próprio cliente (outra pessoa: `404`).

| Estado | `error.code` | Quando |
|---|---|---|
| 404 | `not_found` | Loja não visível ou morada de outro cliente |
| 409 | `store_closed` / `store_paused` | Fora do horário / loja pausou pedidos |
| 409 | `product_unavailable` / `option_unavailable` | Esgotado (`details.product_id` ou `details.option_id`) |
| 409 | `outside_zone` / `outside_radius` | Morada fora da zona de cobertura / do raio da loja |
| 409 | `store_without_location` | Loja sem coordenadas, não é possível medir a distância |
| 422 | `invalid_item` / `invalid_option` | Produto de outra loja, apagado ou inexistente; opção que não é do produto |
| 422 | `invalid_option_selection` | Falta uma escolha obrigatória ou passou do máximo do grupo |
| 503 | `pricing_unavailable` | Não há regra de tarifa activa |

Fórmula da tarifa (inteiros, meio arredonda para cima): distância Haversine em metros × factor de correcção, × valor por km, + taxa base, limitada ao mínimo e ao máximo. Os valores são os da regra publicada em `delivery_pricing_rules` (versionada e imutável depois de publicada); a cotação guarda a versão usada.

### Pedidos do cliente (implementado nos commits 4.3 a 4.6)

Requerem sessão.

| Método | Rota | Objectivo |
|---|---|---|
| POST | `/orders` | Confirmar pedido com uma cotação válida (10 por minuto) |
| GET | `/orders` | Os meus pedidos, mais recentes primeiro. Filtros: `active=1` (em curso) ou `active=0` (terminados), `page`, `per_page` (máx. 50) |
| GET | `/orders/{id}` | Detalhe com itens, três estados e linha do tempo |
| POST | `/orders/{id}/cancel` | Cancelar, só antes de a loja aceitar; `reason` obrigatório (3–300 caracteres) |

**Criar pedido.** Corpo: `quote_id`, `payment_method` (`cash`; `mpesa` responde `422 payment_method_unavailable` até existir o fornecedor) e `notes` opcional (até 300). O cabeçalho `Idempotency-Key` (8 a 80 caracteres: letras, números e `- _ . :`) é obrigatório (`400 idempotency_key_required`); a app gera uma chave por tentativa de confirmação. Repetir o mesmo pedido com a mesma chave devolve o pedido já criado (`200` com `Idempotent-Replayed: true`); a mesma chave com outro pedido responde `422 idempotency_key_reused`. Preços, totais e morada são os da cotação; a app não os envia.

| Estado | `error.code` | Quando |
|---|---|---|
| 404 | `not_found` | Cotação de outro cliente ou inexistente; pedido de outro cliente |
| 409 | `quote_already_used` | A cotação já gerou um pedido (com outra chave) |
| 410 | `quote_expired` | A cotação passou os 10 minutos: pedir outra |
| 409 | `store_paused`, `store_closed`, `store_unavailable`, `outside_zone`, `product_unavailable`, `option_unavailable` | Algo mudou desde a cotação |
| 409 | `invalid_order_transition` | Cancelar depois de a loja aceitar, ou um pedido já terminado |
| 422 | `reason_required` / validação | Motivo em falta |

**Estados do pedido** (`status`): `awaiting_payment`, `pending_partner`, `accepted`, `rejected`, `preparing`, `ready_for_pickup`, `completed`, `cancelled`. **Estado do pagamento** (`payment_status`): `pending`, `paid`, `failed`, `expired`, `cancelled`, `partially_refunded`, `refunded`. A resposta inclui `timeline` (estado, instante, `by` = customer/partner/operator/system, motivo). A comissão e o valor do entregador são internos e nunca saem para o cliente.

### Parceiro (implementado nos commits 4.7 e 4.8, parte de API)

A fila de pedidos da loja. Requer sessão de uma conta que seja membro da loja; pedidos de outras lojas respondem `404`. Um parceiro suspenso vê os pedidos mas as acções respondem `403`. A página `/parceiro` (Filament) que consome estas rotas fica para quando o painel estiver instalado.

| Método | Rota | Objectivo |
|---|---|---|
| GET | `/partner/orders` | Fila: por omissão pedidos em curso, os mais antigos primeiro. Filtros `store_id`, `status[]`, `page`, `per_page`. `meta.pending_count` = pedidos à espera de resposta (para o alerta) |
| GET | `/partner/orders/{id}` | Detalhe: itens com opções, notas, valores, o que cabe à loja e linha do tempo com quem mudou e quando |
| POST | `/partner/orders/{id}/accept` | Aceitar, com `estimated_prep_minutes` (1–240) |
| POST | `/partner/orders/{id}/reject` | Recusar, com `reason` |
| POST | `/partner/orders/{id}/preparing` | Pôr em preparação |
| POST | `/partner/orders/{id}/ready` | Marcar pronto para recolha |

A loja vê o primeiro nome do cliente, nunca o telefone nem a morada (são do entregador). Passos fora de ordem respondem `409 invalid_order_transition`.

### Pagamentos (implementado nos commits 5.1 a 5.8)

- `POST /orders/{order}/payments` — inicia o pagamento electrónico. Exige `Idempotency-Key`. Corpo: `phone` (opcional se a conta já tem telefone). Resposta 201 com `status` (`pending`); repetir com a mesma chave devolve 200 e `Idempotent-Replayed: true`. Erros: `payment_in_progress`, `payment_already_paid`, `payment_not_required` (numerário), `order_not_payable`, `payer_phone_required`, `idempotency_key_reused`, `provider_unavailable` (502). Método sem fornecedor configurado: 422 `payment_method_unavailable` ao criar o pedido.
- `GET /orders/{order}` inclui `payment` com o último pagamento. O estado final vem **do fornecedor** (callback ou reconciliação), nunca da app.
- `POST /webhooks/payments/{provider}` — público, para o fornecedor. Assinatura inválida: 401 sem guardar nada; evento repetido: 200 com `duplicate: true`; referência desconhecida fica guardada para análise.
- Reconciliação: `payments:reconcile` (a cada minuto) consulta no fornecedor pagamentos pendentes há mais de `PAYMENTS_RECONCILE_AFTER_MINUTES` minutos.
- `POST /admin/payments/{payment}/refunds` — só administração (`payments.refund`). Exige `Idempotency-Key`. Corpo: `reason` (5–300) e `amount_minor` (opcional; omitido = o que resta). Erros: `refund_exceeds_paid` (422, com `remaining_minor`), `manual_refund_required` (numerário), `payment_not_refundable`, `provider_refund_failed` (502), `idempotency_key_reused`. Reembolso total anula também o lançamento do razão por lançamentos compensatórios.

### Entregas e despacho (implementado nos commits 5.9 e 6.1 a 6.9, 6.11)

A entrega nasce quando a loja aceita o pedido (estado `unassigned`) e acaba cancelada se o pedido for cancelado. Estados: `unassigned → offered → assigned → at_store → picked_up → at_destination → delivered | failed`; uma oferta recusada ou expirada devolve a entrega a `unassigned`. Passos fora de ordem: `409 invalid_delivery_transition`. Os endpoints `/courier/*` exigem entregador aprovado (`403 courier_not_approved`).

**Entregador**
- `GET/POST /courier/status` — `{ "online": true|false }`. Ficar offline com uma entrega em curso: `409 delivery_in_progress`.
- `POST /courier/location` — `{ latitude, longitude }`, só online (`409 courier_offline`) e dentro de Moçambique (`422 invalid_location`); 12 por minuto. O histórico apaga-se aos 30 dias (`couriers:prune-locations`).
- `GET /courier/offers`, `POST /courier/offers/{id}/accept`, `POST /courier/offers/{id}/decline` — a oferta mostra loja, bairro de destino, ganho e numerário a cobrar; nunca a morada exacta nem o telefone do cliente. Erros: `offer_expired`, `offer_no_longer_available`, `courier_offline`, `courier_busy` (todos 409). Ofertas sem resposta expiram em `DELIVERY_OFFER_TTL_SECONDS` (60) e a entrega volta à fila (`deliveries:expire-offers`).
- `GET /courier/deliveries/active` (ou `data: null`), `POST /courier/deliveries/{id}/arrived-store | picked-up | arrived-destination`. Levantar só com o pedido `ready_for_pickup` (`409 order_not_ready`). O telefone do cliente só aparece com a entrega em curso. O código nunca é devolvido ao entregador.
- `POST /courier/deliveries/{id}/complete` — `{ "code": "1234" }`. Código errado: `422 code_invalid` com `attempts_left`; à 5.ª tentativa `423 code_locked` até o operador desbloquear. Ao concluir: pedido `completed`, numerário marcado como pago e lançamento no razão (se ainda não houver comissão, o lançamento fica pendente e `ledger:post-pending` repete-o).
- `POST /courier/deliveries/{id}/fail` — `{ reason: customer_absent|wrong_address|customer_refused|other, note }` (nota obrigatória em `other`). O pedido não muda: o operador decide.
- `GET /courier/earnings?days=14` — ganhos por dia, de hoje e da semana (hora de Maputo), lidos do razão. `GET /courier/cash` — numerário em posse e limite.

**Cliente**
- `GET /orders/{order}/delivery` — estado, e enquanto a entrega está em curso: entregador (nome, telefone, veículo, matrícula), última posição (se tiver menos de 10 minutos) e o código de confirmação que o cliente diz ao entregador. Depois de terminada, nada disto é devolvido.

**Operação** (permissão `deliveries.dispatch`, operador e administração)
- `GET /admin/deliveries` (por atribuir ou com oferta, com loja, destino e tempo de espera), `GET /admin/couriers/online[?delivery_id=]` (posição, livre ou ocupado, distância à loja), `POST /admin/deliveries/{id}/offer` (`{ courier_id }`; `422 courier_not_available`, `409 delivery_not_unassigned`, `422 cash_limit_reached`), `POST /admin/deliveries/{id}/unlock-code`.

**Numerário** (permissão `cash.manage`)
- `GET /admin/couriers/{id}/cash`, `POST /admin/couriers/{id}/cash-remittances` (`{ amount_minor, note }`; `422 remittance_exceeds_cash`), `POST /admin/cash-remittances/{id}/reverse` (`{ reason }`). Os registos não se alteram: corrigem-se com uma reversão. O limite `COURIER_CASH_LIMIT_MINOR` está vazio até a Yafika o decidir.

### Entregador (proposto)

| Método | Rota proposta | Objectivo |
|---|---|---|
| GET | `/driver/deliveries` | Tarefas do entregador autenticado |
| POST | `/driver/deliveries/{delivery}/accept` | Aceitar atribuição/oferta |
| POST | `/driver/deliveries/{delivery}/pickup` | Confirmar recolha |
| POST | `/driver/deliveries/{delivery}/complete` | Confirmar conclusão com prova/código aprovado |

### Administração/financeiro

Rotas administrativas para aprovações, atribuição, consulta de pagamentos, reembolsos, relatórios e liquidações devem ser desenhadas após definir permissões, segregação de funções e processos financeiros. Não expor rotas administrativas genéricas sem policies.

## 3. Formato de sucesso (implementado no commit 0.6)

```json
{
  "data": { "id": "...", "status": "awaiting_store" },
  "meta": { "page": 1, "per_page": 20, "total": 57 }
}
```

`meta` só aparece quando existe (paginação, totais). O identificador de correlação vai sempre no cabeçalho `X-Request-Id`. Código: `App\Http\Responses\ApiResponse`.

## 4. Formato de erro (implementado no commit 0.6)

```json
{
  "error": {
    "code": "validation_failed",
    "message": "Os dados enviados não são válidos.",
    "details": { "fields": { "address_id": ["O endereço seleccionado não está disponível."] } },
    "request_id": "9b1c2d3e-..."
  }
}
```

- `code` é estável e é o que a app usa para decidir o que fazer; `message` pode ser mostrada ao utilizador.
- `details` é sempre um objecto (vazio quando não há detalhes).
- Erros inesperados (500) nunca mostram mensagem, classe ou ficheiro, excepto com `APP_DEBUG=true` em desenvolvimento.
- Erros de regra de negócio usam `App\Exceptions\ApiException` com o seu próprio `code` e estado HTTP.

| HTTP | `code` | Quando |
| --- | --- | --- |
| 401 | `unauthenticated` | Sem token ou token inválido/expirado |
| 403 | `forbidden` | Autenticado mas sem permissão |
| 404 | `not_found` | Recurso inexistente ou não visível para o utilizador |
| 405 | `method_not_allowed` | Método HTTP errado |
| 409 | `conflict` ou código de negócio | Conflito de estado ou idempotência |
| 422 | `validation_failed` | Dados inválidos; campos em `details.fields` |
| 429 | `too_many_requests` | Limite de pedidos; cabeçalho `Retry-After` |
| 500 | `server_error` | Falha interna |
| 503 | `service_unavailable` | Manutenção ou dependência indisponível |

Não revelar se uma conta existe em fluxos de autenticação/recuperação quando isso facilitar enumeração.

## 5. Códigos HTTP orientadores

- `200` consulta/actualização bem-sucedida;
- `201` recurso criado;
- `202` processamento assíncrono aceite;
- `204` operação sem corpo de resposta;
- `401` não autenticado;
- `403` autenticado sem autorização;
- `404` recurso inexistente ou não visível, segundo política anti-enumeração;
- `409` conflito de estado/idempotência;
- `422` validação/regra de negócio;
- `429` rate limit;
- `5xx` falha interna sem detalhes sensíveis.

## 6. Compatibilidade Flutter

Antes de alterar contrato:

1. procurar todos os consumidores Flutter da rota e campos;
2. mapear DTOs/serializers e tratamento de erros;
3. introduzir alterações retrocompatíveis quando possível;
4. quando houver breaking change, versionar ou manter compatibilidade durante migração;
5. testar integração real entre a aplicação e API.

## 7. Padrões adicionais

- Paginação por cursor se o volume/ordenamento o justificar; caso contrário usar paginação Laravel consistente.
- Filtragem/sort apenas por campos permitidos.
- Nunca aceitar nomes de colunas SQL arbitrários do cliente.
- Restringir payloads e upload de ficheiros por MIME, tamanho, autorização e armazenamento fora da pasta pública quando apropriado.
- `request_id`/correlation ID para rastrear operação entre API, filas e integrações.

## 8. Administração, liquidações e suporte (implementado nos commits 7.1 a 7.8)

Todas as rotas `/admin/*` exigem uma permissão (papel `operador` ou `admin`); sem ela, `403`. Valores em centavos inteiros (`*_minor`, MZN); datas em ISO 8601 com fuso.

### Configurações da plataforma (`settings.manage`, só administração)

| Método e rota | Descrição |
|---|---|
| `GET /admin/settings` | Lista as configurações, com valor actual, valor por omissão, limites e rótulo. |
| `PUT /admin/settings/{key}` | `{ "value": int\|null, "reason": string? }`. Valida limites; guarda o histórico imutável e regista na auditoria. |
| `GET /admin/settings/{key}/history` | Quem mudou, quando, de que valor para que valor e porquê. |

Chaves: `order.store_accept_timeout_minutes`, `order.payment_timeout_minutes`, `order.late_after_minutes`, `delivery.offer_ttl_seconds`, `delivery.cash_limit_minor`.

### Monitor e intervenções (`orders.monitor`, `orders.intervene`)

| Método e rota | Descrição |
|---|---|
| `GET /admin/orders?store_id=&status[]=&late=1` | Pedidos em curso com `minutes_in_status` e `is_late`; `meta.late_after_minutes`. |
| `GET /admin/orders/{id}` | Detalhe: estados do pedido, pagamento e entrega, totais, itens, pagamentos e histórico. |
| `POST /admin/orders/{id}/cancel` | `{ "reason": string, "refund": bool? }`. Cancela em qualquer estado não terminado (e a entrega). Reembolso total só para quem tem `payments.refund`; senão `refund_pending: true`. `409 invalid_order_transition` se já terminou. |
| `POST /admin/deliveries/{id}/reassign` | `{ "reason": string, "courier_id": int? }`. Devolve a entrega à fila (até ser levantada) e, se indicado, oferece logo a outro entregador. |
| `POST /admin/deliveries/{id}/mark-failed` | `{ "reason": "customer_absent"\|"wrong_address"\|"customer_refused"\|"other", "note": string? }`. `409 delivery_already_closed`. |

### Liquidações (`settlements.manage`, só administração)

| Método e rota | Descrição |
|---|---|
| `POST /admin/settlements` | `{ "kind": "store"\|"courier", "week_start": "YYYY-MM-DD" }`. A semana começa numa segunda-feira e já terminou (`422 invalid_period`, `422 period_not_finished`); `409 settlement_exists`, `409 nothing_to_settle`. Cada lançamento do razão entra num só lote. Nos entregadores, o numerário retido desconta-se (`cash_deducted_minor`). |
| `GET /admin/settlements?kind=` | Lotes, mais recentes primeiro. |
| `GET /admin/settlements/{id}` | Lote com as linhas (`sales_minor`, `commission_minor`, `gross_minor`, `cash_deducted_minor`, `net_minor`). |
| `GET /admin/settlements/{id}/export` | CSV (UTF-8 com BOM). |
| `POST /admin/settlements/{id}/paid` | `{ "reference": string }`. Marca como pago uma vez (`409 settlement_already_paid`); depois o lote não se altera. |

### Relatórios e indicadores

| Método e rota | Descrição |
|---|---|
| `GET /partner/reports/sales?from=&to=&store_id=` | Vendas por dia (concluídos), recusados e cancelados à parte; só lojas do parceiro; máximo 93 dias; `meta.totals`. |
| `GET /partner/reports/statement?store_id=` | Extracto das liquidações das lojas do parceiro. |
| `GET /admin/indicators?from=&to=` (`orders.monitor`) | Pedidos, valor, `cancellation_rate_bps`, `avg_delivery_minutes`, `couriers_online`, e dias. Por omissão, hoje (Africa/Maputo). |

### Suporte

| Método e rota | Descrição |
|---|---|
| `POST /orders/{id}/issues` | `{ "category": "missing_item"\|"wrong_item"\|"late"\|"quality"\|"courier"\|"payment"\|"other", "description": string }`. Só o cliente do pedido (outros: `404`). `429 too_many_open_tickets` ao passar 3 em aberto. |
| `GET /orders/{id}/issues` | Os pedidos de ajuda do cliente neste pedido, com a resposta (`resolution`); nunca as notas internas. |
| `GET /admin/tickets?status[]=` (`tickets.manage`) | Fila, mais antigos primeiro (por omissão abertos e em curso). |
| `GET /admin/tickets/{id}` | Detalhe com cliente e notas internas. |
| `POST /admin/tickets/{id}/notes` | `{ "body": string }`. Notas só se acrescentam. |
| `PUT /admin/tickets/{id}/status` | `{ "status": "in_progress"\|"resolved"\|"closed", "resolution": string }` (obrigatória ao fechar). `409 ticket_closed`. |

## 9. Notificações e avaliações (implementado nos commits 8.1 a 8.3 e 8.5)

### Dispositivos e central

| Método e rota | Descrição |
|---|---|
| `POST /me/devices` | `{ "token": string, "platform": "android"\|"ios" }`. Regista o token de push; se o telemóvel mudar de conta, o token passa para a nova. `204`. |
| `DELETE /me/devices` | `{ "token": string }`. Apaga só tokens da própria conta. `204`. |
| `POST /auth/logout` | Aceita `device_token` opcional: apaga o token deste telemóvel. `POST /auth/logout-all` apaga todos. |
| `GET /me/notifications?unread=1&page=&per_page=` | Mais recentes primeiro; `meta.unread_count`. |
| `POST /me/notifications/{id}/read` · `POST /me/notifications/read-all` | Marca como lida(s). |

Cada notificação: `{ id, type, title, body, data, read_at, created_at }`. `data` só leva identificadores (`order_id`, `offer_id`, `delivery_id`); **nunca** o código de entrega. O push leva `notification_id`, `type` e os mesmos identificadores, para a app abrir o ecrã certo.

Tipos: `order_accepted`, `order_rejected`, `order_ready`, `order_picked_up`, `order_delivered`, `order_cancelled` (não avisa quem cancelou), `payment_failed`, `offer_received` (entregador), `store_new_order` (equipa da loja).

### Avaliações

| Método e rota | Descrição |
|---|---|
| `POST /orders/{id}/rating` | `{ "store_rating": 1-5, "courier_rating": 1-5?, "comment": string? }`. Só o cliente, só pedido entregue e até 7 dias depois (`409 order_not_rateable`, `409 rating_window_closed`); `409 already_rated`; `422 no_courier_to_rate`. |
| `GET /orders/{id}/rating` | A avaliação feita, ou `null`. |
| `GET /stores`, `GET /stores/{id}` | Passam a incluir `rating_average` (uma casa decimal, `null` sem avaliações) e `rating_count`. |
| `GET /admin/ratings?store_id=&with_comment=1` (`ratings.moderate`) | Lista para moderação. |
| `POST /admin/ratings/{id}/hide-comment` | `{ "reason": string }`. Esconde o comentário; a nota continua a contar. Auditado. |


## Fotos

As fotos ficam na base de dados e servem-se em `GET /media/{id}/{hash}` (público, sem token, cache de um ano, `ETag`). O `avatar_url`, o `logo_url` e o `image_url` já vêm como endereço completo; a foto nova tem endereço novo, por isso a app pode guardá-la em cache sem se preocupar. A foto de perfil sai em quadrado de até 512 px. No acompanhamento da entrega, `courier.avatar_url` mostra a foto do entregador ao cliente.
