# Yafika — Plano de desenvolvimento do MVP por commits

Versão de 7 de Dezembro de 2026

## Visão geral do MVP

O MVP da Yafika é um marketplace de entregas para a Beira, feito do zero em 10 fases e 96 commits, em cerca de 21 semanas para uma pessoa a tempo inteiro (incluindo 2 semanas de piloto). No fim, um cliente faz um pedido numa loja, paga (M-Pesa ou numerário na entrega), um entregador recolhe e entrega com código de confirmação, e a equipa Yafika acompanha tudo num painel web.

Cada fase termina com algo que funciona de ponta a ponta e pode ser demonstrado. Nenhuma fase depende de uma decisão comercial que ainda não foi tomada: os valores (comissão, tarifas) são configuráveis no painel e nunca ficam escritos no código.

### O que o MVP entrega

| Quem | Onde usa | O que consegue fazer no MVP |
| --- | --- | --- |
| Cliente | App Flutter (Android primeiro) | Registar-se com telefone, ver lojas e produtos, guardar endereços, ver o preço total antes de confirmar, pagar, acompanhar o estado do pedido, mostrar o código ao entregador, avaliar |
| Entregador | App Flutter (mesmo projecto, segundo ponto de entrada) | Registar-se e ser aprovado, ficar online/offline, aceitar ou recusar entregas, marcar recolha, confirmar a entrega com o código, ver os seus ganhos |
| Parceiro (loja) | Painel web (Filament, `/parceiro`) | Gerir loja, horário, categorias e produtos, ligar/desligar disponibilidade, aceitar ou recusar pedidos, marcar "pronto para recolha" |
| Administração e operações | Painel web (Filament, `/admin`) | Aprovar parceiros e entregadores, configurar zonas e tarifas, atribuir entregas, acompanhar pedidos em tempo quase real, gerir pagamentos, reembolsos e liquidações, ver relatórios básicos |

### O que fica fora do MVP

- Tracking GPS contínuo no mapa (o MVP mostra estados e a última posição enviada pelo entregador).
- Carrinho com várias lojas no mesmo pedido.
- Atribuição automática de entregadores por algoritmo (o MVP usa atribuição manual pelo operador, com oferta ao entregador).
- Gestão de stock por quantidades (o MVP usa só "disponível / esgotado").
- Cupões, promoções, programa de fidelidade, carteira digital do cliente.
- App iOS publicada (o código Flutter fica pronto, mas a publicação na App Store vem depois).
- Expansão para outras cidades (o modelo de dados já suporta cidades, mas só a Beira fica activa).

### Decisões assumidas para avançar

O pacote de contexto deixa estas decisões PENDENTES. Para o plano ser executável, assumo a opção mais simples e reversível. Cada uma pode ser trocada sem refazer a arquitectura.

| ID | Decisão | Proposta para o MVP | Porquê |
| --- | --- | --- | --- |
| D-010 | Pedido com várias lojas | Um pedido = uma loja = uma entrega | Simplifica preço, pagamento e despacho |
| D-002 | Tarifa de entrega | Taxa base + valor por km (distância em linha recta × factor de correcção), com mínimo e máximo; valores definidos no painel | Respeita a intenção de cobrar por distância sem depender de uma API de mapas paga |
| D-001 | Comissão Yafika | Percentagem por parceiro, configurável, guardada como cópia em cada pedido | Permite negociar parceiro a parceiro e manter o histórico correcto |
| D-003 / D-004 | Pagamento | Numerário na entrega desde o início + M-Pesa por um adaptador; o pedido só segue para a loja depois de o pagamento ser confirmado pelo servidor (ou se for numerário) | O lançamento não fica bloqueado à espera do contrato com o fornecedor de pagamentos |
| D-005 | Cancelamentos | Cliente cancela sem custo até a loja aceitar; depois disso só a administração cancela | Regra simples, fácil de explicar ao cliente |
| D-007 | Pagamento ao entregador | Ganho calculado por entrega (percentagem da tarifa, configurável), liquidado semanalmente pela administração | Corresponde a "o entregador recebe após a entrega" |
| D-008 | Atribuição | Operador escolhe o entregador; o entregador tem 60 s para aceitar | Controlável numa operação pequena na Beira |
| D-011 | Tracking | Estados do pedido + posição enviada a cada 30 s apenas enquanto há entrega activa | Menos bateria, menos dados pessoais |
| D-012 | Notificações | Push com Firebase Cloud Messaging + notificações dentro da app; SMS só para o código de verificação | Grátis e suficiente para o MVP |
| D-017 | Base de dados | PostgreSQL | Boa integridade, tipos JSON e suporte em hosting gerido |
| D-019 | Moeda | MZN, guardado em centavos (inteiro) + código da moeda | Sem erros de arredondamento |
| D-022 | Idioma | Português, com textos preparados para tradução | É a língua dos utilizadores na Beira |

## Stack e arquitectura

Um único backend Laravel 13 serve três coisas: a API REST `/api/v1` para as apps Flutter, o painel do parceiro e o painel da administração. Isto evita manter um segundo projecto web só para os painéis.

_Diagrama: arquitectura do MVP · 2 apps, 2 painéis, 1 backend (ver o documento partilhado)._

As apps falam só com a API; os painéis web correm dentro do mesmo backend; todas as regras de negócio ficam numa camada única que os dois lados partilham.

| Camada | Escolha | Notas |
| --- | --- | --- |
| Linguagem backend | PHP 8.4 (mínimo 8.3) | Laravel 13 exige PHP 8.3 ou superior |
| Framework | Laravel 13 | Suporte de segurança até ao 1.º trimestre de 2028 |
| Autenticação da API | Laravel Sanctum 4 (tokens Bearer) | Um token por dispositivo, com nome e expiração |
| Papéis e permissões | spatie/laravel-permission 7 + Policies | A versão 7 suporta Laravel 12 e 13 |
| Painéis web | Filament 5 (dois painéis: `/admin` e `/parceiro`) | Tabelas, formulários e filtros prontos; poupa semanas |
| Base de dados | PostgreSQL 17 | Em desenvolvimento pode correr em Docker ou no Laragon |
| Filas e tarefas | Driver `database` no início; Redis quando houver carga | Notificações, expiração de ofertas, callbacks de pagamento |
| Ficheiros (fotos) | Disco `s3` compatível (ou `public` em desenvolvimento) | Fotos de produtos, logótipos, documentos de entregadores |
| Documentação da API | Scramble (gera OpenAPI a partir do código) | A app Flutter consome sempre o contrato publicado |
| Testes e qualidade | Pest 4, Larastan (PHPStan), Laravel Pint | Correm no CI em cada push |
| App móvel | Flutter (versão estável actual) com dois pontos de entrada: `main_cliente.dart` e `main_entregador.dart` | Código partilhado (rede, sessão, tema), duas apps na loja |
| Estado e navegação Flutter | Riverpod + go\_router | Padrão comum e bem documentado |
| Rede Flutter | Dio + modelos gerados (freezed / json\_serializable) | Interceptor para o token e erros padronizados |
| Sessão segura no telemóvel | flutter\_secure\_storage | Nunca guardar o token em SharedPreferences |
| Push | Firebase Cloud Messaging | Backend envia; a app regista o token do dispositivo |
| CI | GitHub Actions | Backend: Pint + Larastan + Pest. Flutter: analyze + test + build APK |

Regras de engenharia que valem para todos os commits: o backend calcula sempre preços e totais; dinheiro em centavos (`bigint`) com coluna de moeda; datas em UTC na base de dados e `Africa/Maputo` na apresentação; cada operação que mexe em pedido + pagamento + entrega corre numa transacção; criar pedido e criar pagamento aceitam um cabeçalho `Idempotency-Key`.

## Repositórios, branches e commits

Dois repositórios no GitHub, um por parte do sistema:

| Repositório | Conteúdo |
| --- | --- |
| `thatgeekdev/yafika_api` | Laravel 13: API `/api/v1`, regras de negócio, base de dados, painéis Filament |
| `thatgeekdev/yafika_delivery` | Flutter: app do cliente e app do entregador |

Uma funcionalidade que mexe na API e na app faz-se primeiro na API (com o contrato documentado) e depois na app, com um pull request em cada repositório.

```
yafika_api/
├── CLAUDE.md                 ← regras para agentes de código
├── docs/                     ← documentos 00–15 + este plano
├── app/
│   ├── Domain/               ← Orders, Deliveries, Payments, Catalog, Pricing
│   ├── Http/Controllers/Api/V1/
│   ├── Filament/Admin/ e Filament/Parceiro/
│   └── Policies/
├── database/migrations/
├── routes/api_v1.php
├── tests/ (Feature, Unit)
└── .github/workflows/backend.yml

yafika_delivery/
├── docs/prototipo/           ← protótipo inicial, só como referência visual
├── lib/
│   ├── core/                 ← rede, sessão, tema, erros
│   ├── features/cliente/
│   ├── features/entregador/
│   ├── main_cliente.dart
│   └── main_entregador.dart
├── test/
└── .github/workflows/mobile.yml
```

### Branches

- `main`: versão estável; só recebe merges de `develop` quando uma fase está terminada e testada.
- `develop`: integração. Recebe os pull requests das branches de trabalho, com CI verde.
- Uma branch de trabalho por commit ou grupo de commits, criada a partir de `develop`: `fase-1/autenticacao`, `fase-4/pedidos`.
- Tags no fim de cada fase: `v0.1.0` (Fase 1), `v0.2.0` (Fase 2) … `v1.0.0` no lançamento.

### Formato dos commits

Conventional Commits, com o âmbito a indicar a parte do sistema: `tipo(âmbito): descrição curta`.

- Tipos: `feat`, `fix`, `test`, `refactor`, `chore`, `docs`, `ci`.
- Âmbitos na API: `api`, `db`, `admin`, `parceiro`, `infra`. Na app: `cliente`, `entregador`, `core` (partilhado), `infra`.
- Exemplo: `feat(api): criar endpoint de cotação de entrega`.

Nas tabelas das fases, cada linha é um commit. A coluna "Pronto quando" diz o que tem de ser verdade (teste a passar ou comportamento visível) antes de fazer esse commit. Um commit pode ficar maior ou ser partido em dois; o importante é que cada um passe nos testes sozinho.

### Aprovação de cada commit

1. Antes de escrever: explicação do que o commit faz, ficheiros, tabelas ou rotas novas, e riscos.
2. Aprovação do dono do projecto.
3. Implementação e testes (formatação, análise estática, testes automáticos).
4. Revisão do diff e dos resultados pelo dono do projecto.
5. Commit e push para a branch de trabalho, só com nova aprovação.
6. Pull request para `develop`, revisto e integrado pelo dono do projecto.

Commits e pull requests ficam em nome do dono do projecto. As migrações da base de dados são corridas por ele.

## Fase 0 — Fundação (1,5 semanas · 10 commits)

No fim desta fase não há funcionalidade de negócio, mas existe um backend e uma app que falam um com o outro, com testes e CI a correr. Tudo o que vem depois assenta aqui.

| # | Commit | O que inclui | Pronto quando |
| --- | --- | --- | --- |
| 0.1 | `chore: inicializar repositório` | `README.md`, `.gitignore` (inclui `.env`), `.editorconfig`, `CLAUDE.md` com as regras do projecto, pasta `docs/` com o pacote de contexto e este plano | `git log` mostra o commit; nenhum segredo no repositório |
| 0.2 | `chore(infra): criar projecto Laravel 13` | `laravel new backend` sem starter kit; `APP_TIMEZONE=UTC`, `APP_LOCALE=pt`, ligação PostgreSQL | `php artisan about` mostra Laravel 13 e PHP ≥ 8.3 |
| 0.3 | `chore(infra): ambiente local com Docker` | `docker-compose.yml` com PostgreSQL 17 e Mailpit; `.env.example` com todas as chaves e comentários, sem valores reais | `docker compose up` + `php artisan migrate` correm sem erros |
| 0.4 | `chore(api): instalar Sanctum e versionar a API` | `php artisan install:api`; ficheiro `routes/api_v1.php` com prefixo `/api/v1`; `GET /api/v1/health` devolve versão e estado da BD | Teste Pest: `/health` responde 200 com JSON esperado |
| 0.5 | `chore: ferramentas de qualidade` | Pest 4, Larastan (nível 6 para começar), Pint; scripts `composer test`, `composer lint`, `composer analyse` | Os três comandos passam localmente |
| 0.6 | `feat(api): formato padrão de respostas e erros` | Envelope `{data, meta}` para sucesso e `{error: {code, message, details}}` para erro; tratamento de 401/403/404/422/429/500; `X-Request-Id` em cada resposta; nunca devolver stack trace em produção | Testes cobrem 404, 422 e 500 com o formato certo |
| 0.7 | `ci: pipeline do backend` | GitHub Actions com serviço PostgreSQL: Pint (só verificar), Larastan, Pest | Pull request mostra o check verde |
| 0.8 | `chore(cliente): criar projecto Flutter` | `flutter create mobile`; pontos de entrada `main_cliente.dart` e `main_entregador.dart`; tema com cores Yafika; go\_router e Riverpod; ecrã de arranque com o slogan | As duas apps abrem no emulador Android |
| 0.9 | `feat(core): cliente HTTP e configuração por ambiente` | Dio com `baseUrl` por ambiente (`--dart-define`), interceptor que converte o envelope de erro numa excepção tipada, ecrã escondido de diagnóstico que chama `/health` | A app mostra "API OK" ligada ao backend local |
| 0.10 | `ci: pipeline da app` | `flutter analyze`, `flutter test`, `flutter build apk --debug` para os dois pontos de entrada | Check verde no pull request |

**Fim da fase:** um pull request aberto corre os dois pipelines e ambos passam; a app em emulador fala com a API local.

## Fase 1 — Identidade, contas e permissões (2 semanas · 12 commits)

No fim desta fase, clientes e entregadores criam conta pelo telemóvel com verificação por SMS, e a administração gere utilizadores e aprova entregadores no painel. Cada pedido à API sabe quem é o utilizador e o que pode fazer.

| # | Commit | O que inclui | Pronto quando |
| --- | --- | --- | --- |
| 1.1 | `feat(db): utilizadores e cidades` | Tabela `users` com telefone em formato internacional (+258…) único, nome, email opcional, `status` (pendente, activo, suspenso), `phone_verified_at`; tabela `cities` com a Beira | Migração corre; factory e teste do modelo |
| 1.2 | `feat(api): papéis e permissões` | spatie/laravel-permission 7; seeder com papéis `cliente`, `entregador`, `parceiro`, `operador`, `admin` e permissões base | Seeder idempotente (corre duas vezes sem duplicar) |
| 1.3 | `feat(api): verificação de telefone por OTP` | Tabela `phone_verifications` com o código guardado em hash, validade de 5 min, máximo 5 tentativas; interface `SmsSender` com driver `log` (desenvolvimento) e lugar para o fornecedor real; limite de pedidos por número e por IP | Testes: código expirado, código errado 5 vezes, reenvio limitado |
| 1.4 | `feat(api): registo de cliente` | `POST /auth/register` (nome, telefone, palavra-passe, código OTP) devolve token Sanctum com o nome do dispositivo | Teste: registo ok; telefone repetido dá 422 |
| 1.5 | `feat(api): login, logout e perfil` | `POST /auth/login`, `POST /auth/logout`, `POST /auth/logout-all`, `GET /me`, `PATCH /me`; tokens expiram em 30 dias; limite de tentativas de login | Testes: token revogado dá 401; 6.ª tentativa falhada dá 429 |
| 1.6 | `feat(api): recuperar palavra-passe` | Pedido de código + redefinição com OTP; todos os tokens antigos são revogados | Teste: token antigo deixa de funcionar após a redefinição |
| 1.7 | `feat(api): contas suspensas e policies base` | Middleware que recusa contas suspensas; `UserPolicy`; testes de acesso cruzado (utilizador A não lê dados do B) | Testes de escalada de privilégios passam |
| 1.8 | `feat(admin): painel de administração` | Filament 5 em `/admin`, login por email para a equipa, acesso só para `operador` e `admin`; gestão de utilizadores, papéis, suspender e reactivar | Um cliente não consegue entrar em `/admin` (teste) |
| 1.9 | `feat(core): sessão segura na app` | flutter\_secure\_storage; `AuthRepository`; interceptor que envia o token e, ao receber 401, limpa a sessão e volta ao login | Teste unitário do interceptor |
| 1.10 | `feat(cliente): ecrãs de conta` | Registo, código OTP, login, recuperar palavra-passe, perfil; validação de número moçambicano | Fluxo completo no emulador contra a API local |
| 1.11 | `feat(entregador): registo e documentos` | API `POST /courier/onboarding` (veículo, matrícula, foto do documento e do rosto, guardadas em disco privado); ecrãs na app do entregador; conta fica pendente até aprovação | Entregador pendente não recebe entregas (teste) |
| 1.12 | `feat(admin): aprovação de entregadores e auditoria` | Fila de aprovação com documentos, aprovar ou rejeitar com motivo; tabela `audit_logs` (quem, o quê, quando, antes e depois) usada a partir daqui em todas as acções da administração | Aprovação fica registada na auditoria (teste) |

**Fim da fase (tag `v0.1.0`):** criar conta de cliente no telemóvel, criar conta de entregador, aprová-la no painel e ver a alteração na app.

## Fase 2 — Parceiros, lojas e catálogo (2 semanas · 10 commits)

No fim desta fase, a administração regista uma loja parceira, o parceiro gere o seu menu no painel web, e o cliente navega pelas lojas e produtos na app. Ainda não se compra nada.

| # | Commit | O que inclui | Pronto quando |
| --- | --- | --- | --- |
| 2.1 | `feat(db): parceiros, lojas e membros` | `partners` (empresa, NUIT opcional, estado, comissão em pontos-base), `stores` (parceiro, cidade, morada, latitude/longitude, telefone, logótipo, publicada, pausada), `store_members` (utilizador, loja, papel dono/funcionário) | Migrações com chaves estrangeiras e índices; factories |
| 2.2 | `feat(db): horários das lojas` | `store_hours` por dia da semana + dias excepcionais (feriados); serviço `StoreAvailability::isOpenAt()` no fuso `Africa/Maputo` | Testes: loja que fecha depois da meia-noite; feriado |
| 2.3 | `feat(db): catálogo` | Categorias globais (Restaurantes, Mercearia, Farmácia…), categorias da loja, `products` (nome, descrição, preço em centavos, moeda, foto, disponível, ordem), grupos de opções e opções com acréscimo de preço (tamanho, extras) | Teste: produto pertence sempre a uma loja; preço nunca negativo (restrição na BD) |
| 2.4 | `feat(admin): registar parceiros` | Criar parceiro e loja, definir comissão, convidar o dono (cria utilizador com papel `parceiro` e envia SMS com link de primeiro acesso) | Acção fica na auditoria; teste do convite |
| 2.5 | `feat(parceiro): painel do parceiro` | Segundo painel Filament em `/parceiro` com multi-loja (um utilizador pode ter várias lojas); dados da loja, horário, botão "pausar pedidos" | Parceiro entra e só vê as suas lojas |
| 2.6 | `feat(parceiro): gestão do catálogo` | Categorias, produtos, opções, upload de foto redimensionada, interruptor disponível/esgotado, ordenação | Produto esgotado deixa de aparecer como comprável na API |
| 2.7 | `feat(api): lojas e menus` | `GET /stores` (filtros: categoria, aberta agora, pesquisa por nome), `GET /stores/{id}`, `GET /stores/{id}/menu`; só lojas publicadas; seeder de demonstração com 5 lojas fictícias da Beira (só em local e staging) | Testes de filtros e de loja não publicada (404) |
| 2.8 | `test(api): isolamento entre parceiros` | Policies `StorePolicy` e `ProductPolicy`; testes no painel e na API | Membro da loja A não lê nem altera a loja B |
| 2.9 | `feat(cliente): início e lista de lojas` | Ecrã inicial com categorias, pesquisa, lojas com estado aberto/fechado, imagens em cache, estados de carregamento e erro | Funciona com rede lenta (simulada) sem bloquear |
| 2.10 | `feat(cliente): loja e detalhe do produto` | Menu por categorias, detalhe com opções obrigatórias e opcionais; o preço mostrado é só indicativo, o oficial vem do servidor | Escolher opções actualiza o preço mostrado |

**Fim da fase (tag `v0.2.0`):** registar uma loja real de teste, o dono criar 10 produtos no painel, e o cliente vê-los na app.

## Fase 3 — Endereços, zonas e cotação de entrega (1,5 semanas · 8 commits)

No fim desta fase, o cliente guarda endereços com ponto no mapa e referência, e o servidor devolve uma cotação fechada (subtotal + entrega + total) válida por 10 minutos. Esta cotação é a base do pedido na fase seguinte.

| # | Commit | O que inclui | Pronto quando |
| --- | --- | --- | --- |
| 3.1 | `feat(db): endereços do cliente` | `addresses` com nome (Casa, Trabalho), bairro, ponto de referência (muito usado na Beira), instruções, latitude/longitude, predefinido | Migração e factory |
| 3.2 | `feat(api): gerir endereços` | CRUD em `/me/addresses` com `AddressPolicy`; máximo de 10 por cliente | Cliente A não vê endereços do B (teste) |
| 3.3 | `feat(db): zonas de cobertura` | `service_zones` (cidade, polígono GeoJSON, activa) + raio máximo de entrega por loja; verificação "ponto dentro do polígono" em PHP, sem extensão PostGIS | Testes com pontos dentro, fora e na fronteira |
| 3.4 | `feat(admin): regras de tarifa versionadas` | `delivery_pricing_rules` (taxa base, valor por km, factor de correcção da distância, mínimo, máximo, percentagem do entregador, válida desde); uma regra publicada nunca é editada, cria-se nova versão; formulário no `/admin` | Não há valores no código; sem regra activa a cotação recusa com erro claro |
| 3.5 | `feat(api): serviço de preços` | `PricingService`: distância (fórmula de Haversine × factor), aplica a regra, arredonda para centavos de forma documentada, devolve o detalhe linha a linha | Testes unitários: mínimo, máximo, arredondamento, distância zero |
| 3.6 | `feat(api): cotação` | `POST /quotes` (loja, endereço, itens com opções): valida loja aberta, itens disponíveis, endereço na zona e no raio; guarda a cotação com preços copiados e validade de 10 min | Testes: loja fechada, produto esgotado, fora da zona, cotação expirada |
| 3.7 | `feat(cliente): endereços com mapa` | Ecrã para escolher o ponto no mapa (flutter\_map; fornecedor de mapas de produção a decidir), usar localização actual, campo de referência obrigatório | Guardar endereço e vê-lo na lista |
| 3.8 | `feat(admin): simulador de tarifas` | Ecrã onde o operador escolhe loja e ponto e vê a cotação com a regra actual ou com uma regra em rascunho | Permite testar uma regra antes de a publicar |

**Fim da fase (tag `v0.3.0`):** no telemóvel, escolher produtos e endereço e ver o total calculado pelo servidor; mudar a regra no painel e ver a nova cotação.

## Fase 4 — Carrinho e pedidos (2,5 semanas · 12 commits)

No fim desta fase, o cliente faz um pedido pago em numerário, a loja aceita-o no painel, prepara-o e marca-o como pronto. O pedido tem três estados separados — pedido, pagamento e entrega — e cada mudança fica no histórico. O pagamento M-Pesa chega na Fase 5 e o entregador na Fase 6.

| # | Commit | O que inclui | Pronto quando |
| --- | --- | --- | --- |
| 4.1 | `feat(db): pedidos e itens` | `orders` com número legível (YF-000123), cliente, loja, cópia do endereço, `status`, `payment_status`, método de pagamento, moeda, subtotal, taxa de entrega, total, comissão copiada, valor para a loja, valor para o entregador, regra de tarifa usada; `order_items` com cópia do nome, preço e opções; `order_status_history` | Restrições: total = subtotal + entrega; valores ≥ 0 |
| 4.2 | `feat(api): máquina de estados do pedido` | Classe `OrderStateMachine` com as transições permitidas e quem pode fazer cada uma; transição inválida devolve 409 | Teste para cada transição válida e inválida |
| 4.3 | `feat(api): criar pedido` | `POST /orders` com `quote_id`, método de pagamento e notas; cabeçalho `Idempotency-Key` obrigatório; numa transacção: confirma cotação válida e não usada, revalida disponibilidade, copia preços, cria pedido | Teste do fluxo feliz e de cotação expirada |
| 4.4 | `test(api): idempotência e concorrência` | Mesma chave duas vezes devolve o mesmo pedido; dois pedidos em paralelo com a mesma cotação: só um passa (bloqueio na linha da cotação) | Testes passam de forma estável em 20 execuções seguidas |
| 4.5 | `feat(api): pedidos do cliente` | `GET /orders` (paginado) e `GET /orders/{id}` com os três estados e a linha do tempo | `OrderPolicy`: só o próprio cliente vê |
| 4.6 | `feat(api): cancelamento pelo cliente` | `POST /orders/{id}/cancel` só antes de a loja aceitar; motivo obrigatório | Depois de aceite devolve 409 |
| 4.7 | `feat(parceiro): fila de pedidos` | Página no `/parceiro` com pedidos novos (actualiza a cada 10 s), alerta sonoro, aceitar com tempo de preparação estimado ou recusar com motivo | Parceiro aceita e o estado muda na app do cliente |
| 4.8 | `feat(parceiro): preparação e pronto para recolha` | Transições "em preparação" e "pronto"; impressão simples do talão do pedido pelo navegador | Histórico mostra quem mudou e quando |
| 4.9 | `feat(api): expirações automáticas` | Tarefas agendadas: cancelar pedidos que a loja não aceitou no prazo configurado e pedidos à espera de pagamento expirado; avisar o cliente | Testes com relógio simulado |
| 4.10 | `feat(cliente): carrinho` | Carrinho local de uma loja de cada vez (aviso ao mudar de loja), quantidades, opções, notas | Carrinho sobrevive a fechar a app |
| 4.11 | `feat(cliente): checkout` | Escolher endereço, pedir cotação, mostrar detalhe do preço, escolher pagamento (por agora só numerário), confirmar; a chave de idempotência é gerada uma vez por tentativa | Carregar duas vezes em "Confirmar" cria um só pedido |
| 4.12 | `feat(cliente): os meus pedidos` | Lista e detalhe com linha do tempo de estados; actualiza a cada 15 s enquanto o pedido está activo (push chega na Fase 8) | Ver o pedido passar de "aguarda loja" a "pronto" |

**Fim da fase (tag `v0.4.0`):** pedido completo do cliente até "pronto para recolha", com pagamento em numerário, sem duplicações.

## Fase 5 — Pagamentos (2 semanas · 10 commits)

No fim desta fase, o cliente paga com M-Pesa (confirmando no telemóvel) ou em numerário, o servidor só aceita o pagamento depois de o confirmar com o fornecedor, e cada metical fica registado num razão financeiro que não se apaga. e-Mola e cartão ficam para depois do MVP, mas usam o mesmo adaptador.

**Pré-requisito:** escolher o fornecedor M-Pesa (API directa da Vodacom ou um agregador) e ter acesso ao ambiente de testes (sandbox). Até lá, os commits 5.1–5.3 e 5.5–5.9 avançam com um gateway falso, e o 5.4 espera.

| # | Commit | O que inclui | Pronto quando |
| --- | --- | --- | --- |
| 5.1 | `feat(db): pagamentos e eventos` | `payments` (pedido, método, fornecedor, referência do fornecedor única, montante em centavos, moeda, estado, tentativas); `payment_events` (payload sem dados sensíveis, autenticidade verificada, processado em, único por fornecedor + id do evento) | Restrições de unicidade testadas |
| 5.2 | `feat(api): interface de gateway` | `PaymentGateway` com iniciar, consultar estado e reembolsar; `FakeGateway` (testes e staging) e `CashGateway` | Testes do pedido pago com o gateway falso |
| 5.3 | `feat(api): iniciar pagamento` | `POST /orders/{id}/payments` com `Idempotency-Key`; o pedido fica "aguarda pagamento" e só vai para a loja depois de pago | Duas chamadas iguais criam um só pagamento |
| 5.4 | `feat(api): adaptador M-Pesa` | Implementação contra o sandbox do fornecedor escolhido; credenciais só em `.env`; timeouts, novas tentativas e registo sem números completos nem segredos | Pagamento real no sandbox muda o pedido para pago |
| 5.5 | `feat(api): callbacks do fornecedor` | Rota pública com verificação de autenticidade (assinatura, token ou origem, conforme o fornecedor); ignora eventos repetidos; processa em fila; confirma referência, montante e moeda antes de marcar como pago, numa transacção | Testes: callback duplicado, montante errado, assinatura inválida, callbacks fora de ordem |
| 5.6 | `feat(api): reconciliação activa` | Tarefa que consulta no fornecedor os pagamentos pendentes há mais de alguns minutos, para não depender só do callback | Pagamento sem callback acaba confirmado (teste com gateway falso) |
| 5.7 | `feat(db): razão financeiro` | `ledger_entries` imutáveis (conta: cliente, loja, entregador, Yafika, fornecedor; débito/crédito; referência); lançamentos criados quando o pedido é concluído ou reembolsado | Soma de cada pedido dá zero; não há `UPDATE` nem `DELETE` no razão |
| 5.8 | `feat(admin): pagamentos e reembolsos` | Lista com filtros, detalhe com eventos, reembolso total ou parcial (pelo fornecedor ou registado como manual), sempre com lançamento compensatório e motivo | Reembolso fica na auditoria e no razão |
| 5.9 | `feat(admin): controlo de numerário` | Valor em posse de cada entregador após entregas em numerário; registo de prestação de contas à Yafika; limite configurável de numerário por entregador | Entregador acima do limite deixa de receber pedidos em numerário |
| 5.10 | `feat(cliente): pagar com M-Pesa` | Escolher M-Pesa, número pré-preenchido, ecrã "confirme no seu telemóvel" a consultar o estado, erro claro e tentar de novo | Pagar no sandbox e ver o pedido seguir para a loja |

**Fim da fase (tag `v0.5.0`):** um pedido pago em M-Pesa no sandbox e outro em numerário, ambos com lançamentos correctos no razão.

## Fase 6 — Entregas e despacho (2,5 semanas · 11 commits)

No fim desta fase, o operador oferece cada entrega a um entregador online, o entregador aceita, recolhe na loja e confirma a entrega com o código que o cliente mostra. O ciclo completo do MVP fica fechado: pedido → pagamento → loja → entregador → cliente.

| # | Commit | O que inclui | Pronto quando |
| --- | --- | --- | --- |
| 6.1 | `feat(db): entregas e ofertas` | `deliveries` (um por pedido, entregador, estado, hora de cada etapa, hash do código, tentativas, validade do código, motivo de falha); `delivery_offers` (entregador, expira em, resposta) | Unicidade: um pedido tem no máximo uma entrega activa |
| 6.2 | `feat(api): disponibilidade e posição do entregador` | `POST /courier/status` (online/offline), `POST /courier/location` aceite só quando online; guarda a última posição e um histórico curto apagado após 30 dias | Entregador offline não aparece no despacho |
| 6.3 | `feat(api): máquina de estados da entrega` | Entrega criada automaticamente quando a loja aceita o pedido; transições: por atribuir → oferecida → atribuída → na loja → recolhida → no destino → entregue / falhada | Testes de transições válidas e inválidas |
| 6.4 | `feat(admin): consola de despacho` | Entregas por atribuir com loja, destino e tempo de espera; entregadores online com última posição e distância à loja; botão "oferecer"; actualiza a cada 10 s | Operador oferece uma entrega em 3 cliques |
| 6.5 | `feat(api): ofertas ao entregador` | Oferta expira em 60 s (tarefa em fila); aceitar ou recusar; aceitação com bloqueio na linha da entrega; recusa ou expiração devolve à fila e avisa o operador | Oferta expirada não pode ser aceite |
| 6.6 | `test(api): dupla atribuição` | Dois entregadores a aceitar ao mesmo tempo: só um fica com a entrega; um entregador não pode ter duas entregas activas no MVP | Teste estável em 20 execuções |
| 6.7 | `feat(api): progresso da entrega` | "Cheguei à loja", "Recolhido" (só se o pedido estiver pronto), "Cheguei ao cliente"; cada passo actualiza o estado do pedido e o histórico | Cliente vê cada passo na app |
| 6.8 | `feat(api): código de confirmação e falhas` | Código de 4 dígitos com gerador seguro, guardado em hash, visível só para o cliente; 5 tentativas e depois bloqueio com intervenção do operador; entrega falhada (cliente ausente, morada errada) com motivo e foto opcional | Código nunca aparece em logs nem na resposta do entregador (teste) |
| 6.9 | `feat(api): ganhos do entregador` | Ao confirmar a entrega: lançamentos no razão (loja, entregador, Yafika) e, se for numerário, soma ao valor em posse; `GET /courier/earnings` por dia e semana | Valores do razão batem com o pedido |
| 6.10 | `feat(entregador): app do entregador` | Interruptor online, oferta com contagem decrescente e som, aceitar/recusar, ecrã da entrega activa com os passos, botão para abrir a navegação no Google Maps, introduzir código, enviar posição a cada 30 s só com entrega activa, ecrã de ganhos | Entrega completa feita num telemóvel real |
| 6.11 | `feat(cliente): acompanhar a entrega` | Nome e veículo do entregador, última posição no mapa, código de confirmação em destaque, contacto com o entregador só enquanto a entrega está activa | Ao terminar, o contacto deixa de estar disponível |

**Fim da fase (tag `v0.6.0`):** primeira entrega real de ponta a ponta na Beira, com três pessoas (cliente, loja, entregador) e um operador.

## Fase 7 — Administração e operações (1,5 semanas · 8 commits)

No fim desta fase, a equipa Yafika consegue operar o dia-a-dia sem mexer na base de dados: vê todos os pedidos ao vivo, intervem quando algo corre mal, muda configurações sem novo deploy e paga parceiros e entregadores a partir do razão.

| # | Commit | O que inclui | Pronto quando |
| --- | --- | --- | --- |
| 7.1 | `feat(admin): monitor de pedidos` | Todos os pedidos activos com filtros por estado e loja; pedidos atrasados em destaque (prazo configurável); detalhe com os três estados e o histórico | Um pedido parado há mais do que o prazo aparece em destaque |
| 7.2 | `feat(admin): intervenções do operador` | Cancelar em qualquer estado com motivo e reembolso, reatribuir entrega, desbloquear código, marcar entrega falhada; tudo auditado | Cada acção aparece na auditoria com o operador |
| 7.3 | `feat(admin): configurações da plataforma` | Tabela de configurações com histórico: prazo de aceitação da loja, tempo da oferta, limite de numerário, prazos de atraso | Mudar um valor tem efeito sem deploy (teste) |
| 7.4 | `feat(admin): liquidações aos parceiros` | Lote semanal gerado a partir do razão (vendas, comissão, valor a pagar); exportar CSV; marcar como pago com referência da transferência | Lote fechado não pode ser alterado; soma bate com o razão |
| 7.5 | `feat(admin): liquidações aos entregadores` | Lote semanal de ganhos, descontando o numerário ainda em posse | Teste com entregas em M-Pesa e em numerário |
| 7.6 | `feat(parceiro): relatórios da loja` | Vendas por dia, pedidos recusados e cancelados, extracto das liquidações | Parceiro só vê os dados das suas lojas |
| 7.7 | `feat(admin): painel de indicadores` | Pedidos por dia, valor transaccionado, tempo médio de entrega, taxa de cancelamento, entregadores online agora | Números conferidos com uma consulta SQL manual |
| 7.8 | `feat(admin): suporte básico` | `POST /orders/{id}/issues` (cliente reporta problema com categoria e texto); tickets no `/admin` com estado e notas internas; botão "Ajuda" no detalhe do pedido na app | Reportar um problema e vê-lo no painel |

**Fim da fase (tag `v0.7.0`):** uma semana simulada de operação fecha com liquidações correctas para lojas e entregadores.

## Fase 8 — Notificações e avaliações (1 semana · 6 commits)

No fim desta fase, cliente e entregador recebem push em cada mudança importante, o parceiro recebe alertas no painel, e o cliente avalia a loja e o entregador depois de receber o pedido.

| # | Commit | O que inclui | Pronto quando |
| --- | --- | --- | --- |
| 8.1 | `feat(api): registo de dispositivos` | `device_tokens` (utilizador, token FCM, plataforma, última utilização); `POST` e `DELETE /me/devices`; tokens inválidos removidos automaticamente | Logout remove o token do dispositivo |
| 8.2 | `feat(api): notificações por evento` | Eventos do domínio (pedido aceite, pronto, recolhido, entregue, oferta recebida, pagamento falhado) geram notificações em fila por FCM e na base de dados; alertas no painel do parceiro; textos em português num ficheiro de tradução; o código de confirmação nunca vai no push | Teste com FCM simulado para cada evento |
| 8.3 | `feat(api): central de notificações` | `GET /me/notifications` e marcar como lidas | Paginação e contagem de não lidas |
| 8.4 | `feat(core): push na app` | firebase\_messaging nas duas apps, pedir permissão, tocar na notificação abre o ecrã certo; o polling passa a ser só recurso quando o push falha | Notificação abre o detalhe do pedido |
| 8.5 | `feat(api): avaliações` | `ratings` (um por pedido; loja 1–5; entregador 1–5; comentário), só para pedidos entregues e até 7 dias depois; média por loja; administração pode ocultar comentários | Segunda avaliação do mesmo pedido dá 409 |
| 8.6 | `feat(cliente): avaliar e ver médias` | Ecrã de avaliação depois da entrega; média e número de avaliações nas lojas | Avaliar e ver a média mudar |

**Fim da fase (tag `v0.8.0`):** um pedido completo sem abrir a app a não ser pelas notificações.

## Fase 9 — Qualidade, deploy e lançamento (2 semanas · 9 commits + piloto)

No fim desta fase, a Yafika está em produção com backups testados, alertas e a app na Google Play. O lançamento público só acontece depois de um piloto fechado de 2 semanas com poucas lojas e entregadores conhecidos.

| # | Commit | O que inclui | Pronto quando |
| --- | --- | --- | --- |
| 9.1 | `test: fluxo crítico de ponta a ponta` | Teste que percorre registo → cotação → pedido → pagamento → loja → entrega → código → razão → liquidação; cobertura mínima de 80% nos domínios Pedidos, Pagamentos e Entregas | Corre no CI em cada pull request |
| 9.2 | `chore(infra): revisão de segurança` | Limites de pedidos em todas as rotas sensíveis, CORS, cabeçalhos de segurança, validação de uploads (tipo e tamanho), teste que falha se uma rota da API não tiver autenticação ou policy, `composer audit` no CI | Nenhuma vulnerabilidade conhecida aberta |
| 9.3 | `chore(infra): desempenho` | Índices revistos, `Model::preventLazyLoading()` fora de produção, cache dos menus, paginação em todas as listas | Endpoints principais abaixo de 300 ms com dados de teste realistas |
| 9.4 | `chore(infra): ambiente de staging` | Hosting gerido (fornecedor a decidir), PostgreSQL gerido, worker de filas, scheduler, armazenamento de ficheiros, HTTPS | App de teste aponta para staging e funciona |
| 9.5 | `ci: deploy automático` | Staging a cada merge em `main`; produção por tag com aprovação manual; migrações só aditivas; modo de manutenção durante o deploy | Rollback ensaiado uma vez |
| 9.6 | `chore(infra): backups e restauro` | Backups diários da BD e dos ficheiros, com recuperação para um ponto no tempo se o fornecedor permitir; restauro testado num ambiente isolado e documentado | Restauro feito e cronometrado |
| 9.7 | `chore(infra): monitorização e alertas` | Logs estruturados sem dados pessoais, captura de erros no backend e no Flutter (Sentry ou semelhante), verificação externa do `/health`, alertas para fila parada e pagamentos pendentes há demasiado tempo | Erro provocado em staging chega como alerta |
| 9.8 | `docs: políticas e manuais` | Termos e política de privacidade (a rever por jurista), procedimentos da operação (pagamento preso, entregador sem resposta, reembolso), manual do parceiro e do entregador | Equipa de operação resolve os 3 casos só com os manuais |
| 9.9 | `chore(cliente): publicação Android` | Ícones, ecrã de arranque, assinatura, build de produção ofuscado, Google Play: teste interno → piloto fechado → produção | Apps aprovadas na Google Play |

**Piloto fechado (2 semanas):** 3 a 5 lojas, 5 a 10 entregadores e clientes convidados. Corrigir o que aparecer em commits `fix(...)`, medir tempo médio de entrega e taxa de problemas, e só então abrir ao público com a tag `v1.0.0`.

## Calendário e decisões por fase

O desenvolvimento leva cerca de 18,5 semanas para uma pessoa a tempo inteiro, mais 2 semanas de piloto: o lançamento público cai por volta da semana 21. Com um agente de código a escrever boa parte do código, o tempo de revisão e de testes em telemóvel real passa a ser o que mais pesa.

_Diagrama: calendário do MVP · 10 fases + piloto, em semanas (ver o documento partilhado)._

As fases correm em sequência porque cada uma usa o que a anterior entregou; Pagamentos (Fase 5) pode adiantar-se à espera do sandbox sem atrasar as Entregas.

### Decisões a fechar antes de cada fase

Nenhuma destas decisões impede o início do projecto. Cada uma só é necessária quando a fase indicada começa.

| Antes da fase | Decisão | Porque bloqueia |
| --- | --- | --- |
| Fase 1 | Fornecedor de SMS para o código de verificação | Sem ele, o registo só funciona em desenvolvimento (driver `log`) |
| Fase 2 | Lista de categorias de lojas do lançamento e primeiras lojas parceiras | Define o seeder e os testes com dados reais |
| Fase 3 | Valores iniciais da tarifa (base, por km, mínimo, máximo) e mapa da zona de cobertura da Beira | O código fica pronto sem eles, mas não há cotações reais |
| Fase 3 | Fornecedor de mapas para produção | Os tiles gratuitos do OpenStreetMap não servem para uso comercial intenso |
| Fase 4 | Prazo para a loja aceitar um pedido; regra de cancelamento confirmada | Entra na máquina de estados e nas tarefas automáticas |
| Fase 5 | Fornecedor M-Pesa, contrato e acesso ao sandbox; comissão por parceiro | Sem sandbox, o commit 5.4 não avança |
| Fase 6 | Percentagem do entregador, limite de numerário em posse | Usados no razão e no despacho |
| Fase 7 | Periodicidade e método das liquidações (transferência, M-Pesa B2C) | Define o formato dos lotes |
| Fase 9 | Fornecedor de hosting e região; jurista para termos e privacidade | Necessário para staging e para a Google Play |

### Primeiro passo

Na API: commit 0.1 (preparar o repositório: `CLAUDE.md`, `README.md`, `docs/`). Na app: limpar as plataformas que não são usadas e mover o protótipo para `docs/prototipo/`. Como o projecto começa do zero, a auditoria do pacote de contexto (documento 14) não se aplica.
