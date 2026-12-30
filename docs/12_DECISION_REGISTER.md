# 12 — Registo de decisões de produto e arquitectura

Este registo evita que o agente de código transforme lacunas em regras inventadas. Cada decisão deve ser confirmada pelo responsável do produto, registando a data, decisão, racional e impacto. Até lá, usar o estado **PENDENTE**.

## Como actualizar

Para cada item, acrescentar: `Estado`, `Decisão`, `Responsável`, `Data`, `Racional`, `Impacto técnico`, `Migração necessária` e `Testes`. Não apagar o histórico de decisões substituídas.

## Decisões pendentes

| ID | Tema | Perguntas a decidir | Proposta inicial (não aprovada) | Estado |
|---|---|---|---|---|
| D-001 | Comissão Yafika | Base de incidência, taxa/fixo, quem paga, mínimos/máximos, vigência, impostos e taxas do gateway | Política configurável e versionada; snapshot no pedido | PENDENTE |
| D-002 | Tarifa de entrega | Distância rodoviária/geográfica/zonas; base, km, mínimos/máximos; peso/volume/urgência; fallback | Serviço de cotação com regras versionadas e detalhe de preço | PENDENTE |
| D-003 | Pagamentos | Provedor exacto para M-Pesa, e-Mola e cartões; contratos, sandbox, callback, consulta e reembolso | Adaptadores independentes por provedor | PENDENTE |
| D-004 | Fluxo de pagamento | Pagamento antecipado, autorização/captura, pagamento após aceitação ou outro; quando o pedido fica confirmado | Separar estado do pedido e pagamento; política explícita | PENDENTE |
| D-005 | Cancelamentos | Quem pode cancelar em cada estado; custos e reembolso total/parcial | Política por estado/actor com histórico | PENDENTE |
| D-006 | Liquidação parceiro | Periodicidade, contas/carteiras, comissões, taxas, aprovação e reconciliação | Ledger e lotes de liquidação auditáveis | PENDENTE |
| D-007 | Remuneração entregador | Fórmula, momento exacto, frequência, método de pagamento, excepções | Tornar elegível após entrega confirmada, sujeita a reconciliação | PENDENTE |
| D-008 | Atribuição de entregadores | Manual, automática ou híbrida; raio, timeout, rejeição, reatribuição e prioridade | MVP híbrido/manual assistido é uma possibilidade | PENDENTE |
| D-009 | Concorrência/stock | Disponibilidade simples ou quantidades; reserva e expiração; itens esgotados | Começar simples se a operação permitir; reserva atómica se houver quantidades | PENDENTE |
| D-010 | Carrinho multi-parceiro | Um pedido pode misturar parceiros? Uma entrega por parceiro? | Um parceiro por pedido no MVP | PENDENTE |
| D-011 | Tracking GPS | Em tempo real ou estados manuais; frequência, consentimento, retenção e acessos | Começar com estados e localização pontual; não recolher GPS contínuo sem necessidade | PENDENTE |
| D-012 | Notificações | Push, SMS, email, WhatsApp? Eventos e preferências? Línguas? | Notificações transaccionais para eventos críticos após escolher fornecedor | PENDENTE |
| D-013 | Avaliações | Cliente avalia parceiro/entregador? Apenas pedido concluído? Moderação? | Permitir apenas após conclusão verificada | PENDENTE |
| D-014 | Perfis e memberships | Utilizador pode ser cliente e entregador? Parceiro tem vários colaboradores? | Utilizador pode ter múltiplos papéis; associação a parceiro separada | PENDENTE |
| D-015 | Onboarding/KYC | Dados/documentos necessários para parceiros e entregadores, verificação e retenção | Aprovação manual inicial com permissões limitadas | PENDENTE |
| D-016 | Alojamento | Fornecedor, região, PHP runtime, BD gerida, cache, storage e custos | Hosting gerido com backups/monitorização | PENDENTE |
| D-017 | Motor de base de dados | PostgreSQL, MySQL/MariaDB, versão e migração | PostgreSQL se backend novo, salvo restrições do hosting/equipa | PENDENTE |
| D-018 | Cidades e zonas | Beira apenas no MVP? Zonas de cobertura, expansão e regras locais | Configuração por cidade/área sem activar expansão prematura | PENDENTE |
| D-019 | Moeda e arredondamento | MZN apenas? Casas decimais, formatação, impostos e reconciliação | MZN no MVP; armazenar moeda e precisão exacta | PENDENTE |
| D-020 | Confirmação de entrega | Código, OTP, QR, assinatura, foto ou combinação; tentativas e fallback | Código de uso único com expiração e rate limit | PENDENTE |
| D-021 | Suporte e disputas | Como cliente/parceiro/entregador reporta problema; SLA e evidência | Processo administrativo básico antes de automatizar | PENDENTE |
| D-022 | Idiomas | Português apenas ou também inglês/idiomas locais? | Português no MVP, preparado para localização | PENDENTE |
| D-023 | Portal administrativo | Flutter, web portal existente ou outra interface? | Descobrir; separar API e autorização | DESCOBRIR |
| D-024 | Laravel alvo | Versão actual, compatibilidade e caminho Laravel 12→13 | Laravel 13 para novo backend; upgrade faseado se existente em 12 | DESCOBRIR/PENDENTE |

## Decisões técnicas que podem avançar sem regras comerciais

Com cautela e após auditoria, podem avançar componentes neutros: estrutura de API, validação, autenticação, autorização, logs de auditoria, health checks, testes, idempotência genérica, adaptadores de integração sem credenciais, versionamento de configurações e migrations aditivas. Não activar cálculo, cobranças ou liquidações com valores fictícios.

## Prioridade de resolução

Resolver primeiro D-010 (modelo de pedido multi-parceiro), D-001, D-002, D-003, D-004, D-005, D-006, D-007, D-008 e D-009 antes de fechar o modelo financeiro e operacional. Resolver D-014 e D-015 antes de terminar a autorização/onboarding. D-016 e D-017 antes de preparar produção.
