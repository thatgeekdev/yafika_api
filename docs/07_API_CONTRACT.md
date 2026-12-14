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

## 3. Formato de sucesso — exemplo

```json
{
  "data": {
    "id": "public-id",
    "status": "pending_partner"
  },
  "meta": {
    "request_id": "trace-id"
  }
}
```

O formato exacto deve harmonizar-se com a API existente e com os parsers Flutter.

## 4. Formato de erro — exemplo

```json
{
  "message": "Os dados submetidos são inválidos.",
  "errors": {
    "address_id": ["O endereço seleccionado não está disponível."]
  },
  "meta": {
    "request_id": "trace-id"
  }
}
```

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
