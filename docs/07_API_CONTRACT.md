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

### Autenticação e conta

| Método | Rota proposta | Objectivo |
|---|---|---|
| POST | `/auth/register` | Registo de cliente; nunca permitir auto-atribuição de papéis privilegiados |
| POST | `/auth/login` | Autenticação e emissão de token |
| POST | `/auth/logout` | Revogar token actual |
| POST | `/auth/logout-all` | Revogar sessões/tokens, se suportado |
| GET | `/me` | Perfil e permissões necessárias à UI |
| POST | `/auth/forgot-password` | Recuperação, se suportada |
| POST | `/auth/reset-password` | Repor password por fluxo verificado |

### Cliente e catálogo

| Método | Rota proposta | Objectivo |
|---|---|---|
| GET | `/partners` | Descobrir parceiros publicados/activos |
| GET | `/partners/{partner}` | Detalhes públicos |
| GET | `/categories` | Categorias |
| GET | `/products` | Produtos/serviços filtrados |
| GET | `/products/{product}` | Detalhe de item |
| GET/POST/PUT/DELETE | `/addresses` | Endereços do utilizador autenticado |

### Cotação e pedidos

| Método | Rota proposta | Objectivo |
|---|---|---|
| POST | `/delivery-quotes` | Pedir cotação para carrinho/endereço |
| POST | `/orders` | Confirmar pedido com cotação válida |
| GET | `/orders` | Listar pedidos visíveis ao actor |
| GET | `/orders/{order}` | Detalhe autorizado |
| POST | `/orders/{order}/cancel` | Pedir cancelamento, sujeito a política |

### Parceiro e entregador

| Método | Rota proposta | Objectivo |
|---|---|---|
| GET | `/partner/orders` | Pedidos do parceiro autenticado |
| POST | `/partner/orders/{order}/accept` | Aceitar |
| POST | `/partner/orders/{order}/reject` | Rejeitar, com motivo permitido |
| POST | `/partner/orders/{order}/ready` | Marcar pronto |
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
