# 10 — Operações, ambientes e deployment

## 1. Ambientes

**Proposta mínima:** `local`, `staging` e `production`, cada um com credenciais, base de dados, storage, tokens de pagamento e domínios independentes. Não copiar secrets ou dados pessoais de produção para local.

## 2. Alojamento

O requisito discutido foi preferência por alojamento gerido. Fornecedor, região, runtime, banco de dados, cache, queue e storage ainda não estão confirmados. Comparar opções com critérios: suporte PHP requerido, gestão de base de dados, backups/PITR, região/latência, disponibilidade, custos, logs, scaling, segurança e facilidade de operação em Moçambique.

Não escolher um fornecedor com base apenas em preço. Evitar depender de funcionalidades que o fornecedor não oferece sem documentar alternativa.

## 3. Produção Laravel

Checklist a adaptar ao hosting:

- HTTPS/TLS e domínio correcto;
- `APP_ENV=production`, `APP_DEBUG=false`;
- secrets no gestor de ambiente, nunca no repositório;
- `APP_KEY` persistente e protegida;
- `composer install --no-dev --prefer-dist --optimize-autoloader`;
- executar migrations de forma controlada e com backup;
- optimização de config/routes/views conforme versão;
- permissões correctas em `storage` e `bootstrap/cache`;
- servir apenas o directório `public/`;
- worker de filas supervisionado se filas forem usadas;
- scheduler configurado se existirem tarefas agendadas;
- health checks sem expor informação sensível;
- logs centralizados e alertas;
- plano de rollback para releases e migrations.

Não assumir que estes comandos são idênticos entre versões Laravel; confirmar docs da versão exacta.

## 4. Filas e tarefas agendadas

Usar filas para callbacks, notificações, reconciliação e tarefas demoradas quando o fluxo exigir. Garantir idempotência e retries limitados. Definir `failed_jobs`, alertas, política de backoff e replay seguro. Scheduler deve ser configurado uma só vez por ambiente conforme hosting.

## 5. Backups e recuperação

- backup automático da BD com cópias fora do servidor principal;
- cifragem em trânsito e repouso;
- retenção e acesso limitados;
- snapshots/PITR se o fornecedor suportar e o risco justificar;
- backups de media/documentos separados;
- teste de restore para base isolada;
- registar data, duração, resultado e responsável;
- definir RPO/RTO e plano de incidente.

Um backup que nunca foi restaurado não é uma estratégia de recuperação validada.

## 6. Observabilidade

Medir disponibilidade da API, latência, taxas 4xx/5xx, falhas de login, filas pendentes, falhas de webhooks, divergências de pagamentos, tempo de aceitação e entrega, falhas de notificações e backups. Usar correlation/request IDs. Alertar para incidentes accionáveis, sem enviar dados sensíveis nos alertas.

## 7. Deploy seguro

1. Rever diff e changelog.
2. Executar testes e análise estática em CI.
3. Fazer backup quando houver alteração de schema/dados.
4. Deploy em staging e executar smoke tests.
5. Fazer deploy de produção em janela adequada, com rollback preparado.
6. Executar migrations compatíveis e tarefas pós-deploy.
7. Verificar health checks e fluxos críticos.
8. Monitorizar logs e métricas.

Nunca executar migrations destrutivas ou resets em produção como parte de um deploy normal.
