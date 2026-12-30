# 13 — Roadmap de implementação e critérios de aceitação

## Princípio de execução

Não desenvolver todo o sistema numa única alteração. O agente de código deve trabalhar em fases pequenas, com estado inicial conhecido, testes e commits lógicos. A ordem pode ser ajustada após auditoria, mas dependências e decisões pendentes devem ser respeitadas.

## Fase 0 — Auditoria e inventário

**Actividades:** mapear repositórios Flutter/backend; versões; estrutura; fluxos UI; modelos; migrations; rotas; serviços; packages; testes; deploy; ambientes; estado Git.

**Entregáveis:** `docs/AUDIT_CURRENT_STATE.md`, mapa de módulos, fluxos encontrados, riscos, lista de lacunas e proposta priorizada.

**Aceitação:** nenhuma alteração funcional; evidências com caminhos/linhas; secrets não expostos; alterações locais preservadas.

## Fase 1 — Decisões e baseline técnico

**Actividades:** resolver decisões bloqueadoras; confirmar Laravel/PHP/DB; confirmar arquitectura Flutter; definir API convention; ambientes; CI base.

**Aceitação:** decisões registadas; versões compatíveis; ambiente local reproduzível; testes baseline documentados.

## Fase 2 — Identidade e acessos

**Actividades:** autenticação, tokens, registo/login, recuperação conforme âmbito, estados de conta, papéis/permissões, policies, gestão de dispositivos se necessário.

**Aceitação:** testes para autenticação, revogação, suspensão, escalada de privilégios e acesso cruzado; Flutter integrado.

## Fase 3 — Parceiros, catálogo e endereços

**Actividades:** onboarding, aprovação, estabelecimentos, membros, catálogo, disponibilidade, endereços e zonas.

**Aceitação:** parceiro só gere recursos próprios; itens publicados/indisponíveis tratados; dados validados no servidor.

## Fase 4 — Cotação e pedidos

**Actividades:** definir modelo de carrinho/pedido; cálculo de preço; snapshots; idempotência; estados e histórico; cancelamentos iniciais aprovados.

**Aceitação:** total autoritativo no backend; pedido não duplica; preços históricos não mudam; transições e concorrência testadas.

## Fase 5 — Entregas e operações

**Actividades:** entidade delivery; atribuição; aceitação/rejeição; recolha; progresso; confirmação; gestão de falhas e suporte.

**Aceitação:** não há dupla atribuição; entregador vê só entregas permitidas; código/prova não pode ser reutilizado; estado auditado.

## Fase 6 — Pagamentos e finanças

**Pré-condição:** D-001 a D-007 resolvidas e fornecedor(es) escolhido(s), com sandbox oficial disponível.

**Actividades:** adaptador de gateway, pagamentos, webhooks, reconciliação, comissões, refunds, ledger e liquidações.

**Aceitação:** assinatura/autenticidade verificada; idempotência; valor/moeda validados; reconciliação testada; nenhum segredo no Flutter/logs; aprovação operacional documentada.

## Fase 7 — Integração ponta-a-ponta Flutter

**Actividades:** substituir dados mock por API, sessão segura, estados de erro, fluxos por perfil, notificações/tracking se aprovados.

**Aceitação:** fluxos críticos executados em emulador/dispositivo contra staging; contrato API documentado; regressões visuais/funcionais verificadas.

## Fase 8 — Produção e operação

**Actividades:** hosting, DNS/TLS, secrets, backups/PITR, monitorização, CI/CD, runbooks, incident response, restore drill.

**Aceitação:** deploy reproduzível; smoke tests; backup restaurado em ambiente isolado; alertas accionáveis; rollback praticável.

## Estrutura de commits sugerida

Os commits devem reflectir as alterações reais e passar os testes relevantes. Não fazer commit se a árvore inicial contiver trabalho de outra pessoa sem compreender o diff.

1. `docs: add Yafika product and technical context`
2. `chore: establish backend quality baseline`
3. `feat: implement secure API authentication`
4. `feat: add role and resource authorization`
5. `feat: implement partner and catalog management`
6. `feat: add customer address management`
7. `feat: implement delivery quotation and order lifecycle`
8. `feat: implement delivery assignment and proof of delivery`
9. `feat: integrate payment provider` (apenas após decisão/sandbox)
10. `feat: add financial reconciliation and settlements`
11. `feat: integrate Flutter app with API`
12. `test: add end-to-end critical flow coverage`
13. `chore: prepare production deployment and monitoring`

A lista não exige que se crie um commit para cada ponto; ajustar ao tamanho real das alterações. Nunca fazer push sem autorização explícita.
