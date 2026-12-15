# 00 — Project brief: Yafika Delivery Market

## 1. Resumo executivo

**Yafika Delivery Market** é uma plataforma digital de marketplace e entregas, concebida inicialmente para a cidade da Beira, Moçambique. A ambição é ligar consumidores, comerciantes/parceiros e entregadores numa experiência digital integrada, com administração e controlo operacional. O posicionamento de marca discutido é **“Fast. Reliable. Delivered.”**

A aplicação móvel foi iniciada em Flutter. A visão técnica discutida prevê um backend Laravel que disponibiliza uma API REST e uma base de dados central. A plataforma deverá suportar autenticação, gestão de contas e perfis, catálogo, pedidos, entregas, pagamentos e operações de suporte/gestão. A solução deverá começar com um MVP viável e evoluir sem criar complexidade prematura.

## 2. Factos explicitamente conhecidos

| Tema | Estado conhecido | Classificação |
|---|---|---|
| Nome | Yafika Delivery Market | CONFIRMADO |
| Slogan | “Fast. Reliable. Delivered.” | CONFIRMADO |
| Mercado inicial | Beira, Moçambique | CONFIRMADO |
| Expansão | Outras cidades e mercados africanos são objectivo futuro | CONFIRMADO |
| Cliente móvel | Flutter 3.32.4 foi indicado no contexto anterior | CONFIRMADO, validar versão actual |
| Demonstração original | Existia uma demonstração Flutter sem backend, base de dados ou integrações reais de pagamento | CONFIRMADO para a versão descrita; DESCOBRIR estado actual |
| Backend pretendido | Laravel 12 + API REST | CONFIRMADO como decisão anterior; reavaliar versão de destino |
| Autenticação | Sanctum | CONFIRMADO como escolha arquitectural discutida |
| Autorização | Spatie Laravel Permission + Policies/Gates | CONFIRMADO como escolha arquitectural discutida |
| Perfis funcionais | Cliente, parceiro, entregador e administrador | CONFIRMADO |
| Operações/logística | Camada de operações/logística foi mencionada | CONFIRMADO como necessidade; forma de modelação PENDENTE |
| Pagamentos pretendidos | M-Pesa, e-Mola e cartão foram considerados | CONFIRMADO como intenção; integrações reais PENDENTES |
| Código de entrega | Foi considerado um código para confirmar a entrega | CONFIRMADO como requisito conceptual; desenho PENDENTE |
| Cálculo de entrega | Foi considerada a distância como factor | CONFIRMADO como intenção; fórmula PENDENTE |
| Pagamento ao entregador | Foi referido que o entregador recebe após a entrega | CONFIRMADO como intenção; processo e prazo PENDENTES |
| Alojamento | Pretendia-se alojamento gerido | CONFIRMADO como preferência anterior; fornecedor PENDENTE |
| Lançamento | Foi discutido um lançamento inicial único | CONFIRMADO como plano anterior; validar calendário/estado actual |

## 3. Contexto de desenvolvimento local anteriormente reportado

Os seguintes detalhes foram mencionados em conversas anteriores e devem ser tratados como **[DESCOBRIR / VALIDAR]**, não como prova do estado actual:

- Sistema operativo: Windows 11 Pro 25H2.
- Ambiente local: Laragon.
- Directório Flutter anteriormente indicado: `C:\laragon\www\side\flutter\flutter`.
- Directório do projecto Flutter anteriormente indicado: `C:\laragon\www\yafika`.
- Flutter anteriormente indicado: 3.32.4.
- Backend pretendido: Laravel 12, Sanctum e Spatie Laravel Permission.

O agente de código deve verificar os caminhos reais no computador/repositório onde estiver a trabalhar. Não criar pastas ou mover projectos com base nestes caminhos sem confirmação.

## 4. O que este documento não afirma

Não se conhece, com evidência suficiente nesta conversa, a estrutura actual do repositório, o estado actual da interface Flutter, os endpoints já criados, o esquema real da base de dados, os fornecedores de pagamento contratados, o preço final dos serviços, as comissões, as políticas de reembolso ou o fornecedor de alojamento. Estes elementos devem ser descobertos no código ou registados como decisões pendentes.

## 5. Visão de produto

A Yafika deverá permitir que:

- um cliente encontre ofertas/estabelecimentos, seleccione itens, indique destino, conheça os custos antes de confirmar e acompanhe o pedido;
- um parceiro mantenha a sua presença comercial, catálogo e disponibilidade, e processe os pedidos recebidos;
- um entregador receba e execute tarefas de recolha/entrega, com estados operacionais claros e confirmação da conclusão;
- a equipa administrativa/operacional supervise utilizadores, parceiros, catálogo, pedidos, entregas, pagamentos e incidentes, segundo permissões explícitas.

Estas são capacidades-alvo. A sua disponibilidade por perfil, sequência exacta e prioridade dependem da auditoria e das decisões do produto.

## 6. Princípios de produto

1. **Confiança:** preço transparente antes da confirmação; estados compreensíveis; prova de pagamento e entrega.
2. **Simplicidade do MVP:** começar com fluxos essenciais e uma operação controlável na Beira.
3. **Mobile-first:** a aplicação Flutter é o principal ponto de contacto previsto.
4. **Backend autoritativo:** preços, permissões, totais e estados são calculados/validados no servidor.
5. **Rastreabilidade:** operações críticas e movimentos financeiros devem ser auditáveis.
6. **Resiliência:** chamadas repetidas, falhas de rede e callbacks duplicados não podem duplicar pedidos nem cobrar duas vezes.
7. **Expansão sem sobre-engenharia:** permitir configuração por cidade/zona/parceiro, sem começar com microserviços desnecessários.
8. **Privacidade e segurança:** recolher apenas dados necessários e limitar o acesso.

## 7. Objectivo do agente de código

O agente de código deverá actuar como engenheiro de software responsável por analisar e evoluir a solução existente, não como gerador de uma aplicação fictícia a partir de uma descrição. Deve primeiro auditar os repositórios e produzir um mapa verificável do que existe; depois propor arquitectura e plano; finalmente implementar gradualmente Flutter, backend e dados, com testes e documentação.
