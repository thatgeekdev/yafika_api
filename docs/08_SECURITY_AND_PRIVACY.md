# 08 — Segurança e privacidade

## 1. Princípios

Segurança por defeito, menor privilégio, validação server-side, dados mínimos, segredos fora do código, auditoria de operações críticas e recuperação testada. O frontend é não confiável, mesmo sendo a própria aplicação Flutter.

## 2. Autenticação

- Sanctum para API tokens móveis, se confirmado como compatível com a versão Laravel instalada.
- Guardar passwords usando o driver de hashing moderno suportado pela versão/configuração PHP; avaliar Argon2id e custo adequado ao servidor. Não armazenar passwords em texto nem fazer hash manual duplicado.
- Política de passwords proporcional ao risco, UX e recuperação segura; não inventar regras sem considerar utilizadores e canais de suporte.
- Rate limit por IP e identificador normalizado, com mensagens de erro que não revelem contas.
- Expiração e revogação de tokens; permitir revogar dispositivo perdido quando fizer parte do âmbito.
- Armazenar tokens Flutter em secure storage do sistema operativo.
- Proteger recuperação de password e verificação de telefone/email contra abuso.

## 3. Autorização

- `auth:sanctum` nas rotas privadas.
- Middleware para conta activa e verificação do estado de aprovação quando relevante.
- Policies/Gates por recurso; Spatie para papéis/permissões.
- Verificar propriedade/associação em cada pedido, produto, endereço, pagamento e entrega.
- Não confiar em `user_id`, `partner_id`, `driver_id`, role ou permission enviados no body.
- Cobrir testes de acesso cruzado (IDOR) entre clientes, parceiros e entregadores.

## 4. Protecção da API

- HTTPS e TLS válido em todos os ambientes expostos.
- Rate limit para login, registo, reset, criação de pedidos, pagamento, códigos de entrega e webhooks.
- CORS restritivo apenas para clientes web; lista exacta de origens por ambiente. Não usar `*` com credenciais.
- Limitar tamanho de payloads, uploads, paginação e filtros.
- Protecção contra mass assignment, SQL injection e XSS nos contextos aplicáveis; usar validação e ORM com parâmetros.
- Desactivar debug em produção; não devolver stack traces.
- Não permitir que o cliente altere estados directamente por `PATCH` arbitrário; usar acções de domínio explícitas.

## 5. Pagamentos e informação sensível

- Nunca guardar PAN completo, CVV, PIN, passwords de carteiras móveis ou credenciais dos provedores.
- Usar página/SDK/tokenização oficial do fornecedor quando aplicável.
- Guardar apenas referências, estados, montantes, moeda e metadados estritamente necessários.
- Verificar webhook/assinatura segundo a documentação do fornecedor.
- Ocultar/mascarar dados pessoais e identificadores em logs.

## 6. Auditoria e logging

Registar eventos tais como: registo/login/logout; alteração de papel/permissão; aprovação/suspensão de parceiro; alterações de preços; criação/alteração/cancelamento de pedido; atribuição/re-atribuição de entrega; confirmação de recolha/entrega; criação de reembolso; reconciliação; liquidação; mudança de configurações sensíveis.

Cada evento deve incluir actor, acção, tipo/ID do subject, timestamp, resultado e contexto mínimo. IP/user-agent só quando necessário e conforme política de retenção. Usar allowlist de metadados. **Nunca** registar passwords, tokens, códigos de entrega, credenciais, dados completos de pagamento ou payloads sensíveis sem filtragem.

## 7. Privacidade

- Identificar dados pessoais recolhidos, finalidade, fundamento, retenção e quem pode aceder.
- Localização GPS e endereços merecem protecção especial; recolher apenas durante o período e para a finalidade necessários.
- Definir pedidos de acesso/correcção/apagamento ou anonimização segundo obrigações aplicáveis e preservação de registos financeiros.
- Não colocar dados pessoais reais em ambientes de teste sem autorização e medidas adequadas.
- Rever política de privacidade e termos com profissionais competentes antes de lançamento.

## 8. Segredos e ambientes

- `.env` nunca vai para Git.
- Usar gestor de segredos/variáveis seguras no alojamento; separar local, staging e produção.
- Rodar segredos após exposição; nunca colocar chaves em código Flutter.
- Não incluir tokens reais nos screenshots, documentação, issues ou logs.

## 9. Backups e recuperação

- Definir RPO/RTO com base no risco e capacidade operacional.
- Backups automáticos, cifrados, externos ao servidor principal e com retenção definida.
- Testar restauração regularmente para ambiente isolado.
- Monitorizar falhas e garantir que o processo de recuperação está documentado.
- Backups não substituem controlo de acesso nem auditoria.

## 10. Testes de segurança mínimos

Registo não pode atribuir admin; cliente não acede a pedido alheio; parceiro não acede a outro parceiro; entregador não acede a entrega não atribuída; conta suspensa não opera; webhook inválido é rejeitado; callback duplicado não duplica movimento; rate limit activa; logs não contêm secretos; uploads rejeitam conteúdo/tamanho não permitido.
