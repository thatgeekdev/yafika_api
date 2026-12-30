# 01 — Produto, âmbito e limites

## 1. Proposta de valor

A Yafika pretende simplificar a descoberta/compra de produtos ou serviços locais e a sua entrega, proporcionando aos parceiros um canal digital de pedidos e aos entregadores uma forma organizada de receber e executar entregas.

## 2. Componentes funcionais do produto

### A. Experiência do cliente

**Capacidades-alvo:** registo e autenticação; gestão de perfil e contactos; gestão de endereços; descoberta de parceiros e catálogo; pesquisa/filtros se já previstos; consulta de detalhes e disponibilidade; carrinho ou selecção de itens; cotação dos custos; criação e consulta de pedidos; pagamento pelos métodos suportados; acompanhamento do estado; confirmação da entrega; histórico e suporte.

**PENDENTE/DESCOBRIR:** favoritos, promoções, cupões, multi-vendor cart, pesquisa geográfica avançada, chat, avaliações e notificações push.

### B. Experiência do parceiro

**Capacidades-alvo:** perfil comercial; dados do estabelecimento; gestão de catálogo e disponibilidade; recepção de pedidos; aceitar/rejeitar quando permitido; actualizar preparação e disponibilidade para recolha; consultar histórico e estado financeiro.

**PENDENTE:** múltiplas filiais por parceiro, vários utilizadores por parceiro, gestão de inventário quantitativo, horários, pausas, promoções, comissões diferenciadas e portal web.

### C. Experiência do entregador

**Capacidades-alvo:** perfil de entregador; disponibilidade operacional; consulta/aceitação de tarefas se a política o permitir; recolha; actualização de progresso; confirmação de entrega através do mecanismo aprovado; histórico.

**PENDENTE:** onboarding e validação documental, atribuição automática, mapa em tempo real, prova fotográfica, assinatura, entregas agrupadas, saldo e periodicidade de pagamento.

### D. Administração e operações

**Capacidades-alvo:** gestão de contas e acessos; aprovação/gestão de parceiros e entregadores; supervisão de catálogo, pedidos, entregas e pagamentos; configuração de regras autorizadas; resolução de incidentes; consulta de auditoria e relatórios.

As acções administrativas devem ser separadas por permissão. “Administrador” não deve significar acesso irrestrito por defeito. A função de super-administrador é uma capacidade técnica excepcional e deve ter protecção reforçada.

## 3. Âmbito de MVP recomendado — proposta

O MVP deve validar a cadeia completa e mensurável:

1. criação e autenticação de contas;
2. onboarding mínimo de parceiro e entregador, com aprovação administrativa;
3. catálogo básico e disponibilidade simples;
4. endereço do cliente e cotação do custo;
5. pedido de um parceiro por encomenda (proposta para reduzir complexidade inicial; confirmar);
6. aceitação/preparação pelo parceiro;
7. atribuição e execução da entrega;
8. pagamento por um método real em ambiente controlado, ou pagamento manual/registado apenas se o modelo operacional for aprovado;
9. confirmação da entrega;
10. registo financeiro e consulta administrativa;
11. logs, testes, backups e suporte operacional.

Não activar pagamentos reais nem liquidações automáticas sem validação contratual, técnica, contabilística e operacional.

## 4. Fora do âmbito até decisão explícita

Não assumir como requisitos: entregas internacionais, marketplace multi-país, multi-moeda, multi-armazém, subscrições, crédito, carteira digital do cliente, pontos de fidelização, publicidade, leilões, negociação de preço, split payment automático, despacho por IA, microserviços, blockchain ou rastreio contínuo de localização.

## 5. Critério de sucesso do produto

O sucesso do MVP deve ser medido por métricas verificáveis que o proprietário do produto definirá: pedidos criados/concluídos, taxa de aceitação do parceiro, taxa de sucesso da entrega, tempo de ciclo, cancelamentos, falhas de pagamento, divergências financeiras, parceiros activos e satisfação. Não inventar metas numéricas sem baseline e decisão.
