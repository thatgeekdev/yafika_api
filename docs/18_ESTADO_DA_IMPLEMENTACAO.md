# 18 — Estado da implementação (15 de Dezembro de 2026)

Resumo do que o plano (`16_PLANO_MVP.md`) já tem feito, do que ficou de fora e porquê, e do que tem de ser validado fora deste ambiente. Cada linha do plano é um commit; os commits estão em branches empilhadas (cada uma parte da anterior) para o merge por pull request, pela ordem abaixo.

## Branches (API, por ordem de merge)

`fase-0/preparar-repositorio` → `fase-0/infra-api` → `fase-1/autenticacao` → `fase-2/lojas-e-catalogo` → `fase-3/moradas-e-cotacao` → `fase-4/pedidos` → `fase-5/pagamentos` → `fase-6/entregas` → `fase-7/administracao` → `fase-8/notificacoes` → `fase-9/qualidade`

## Branches (app, por ordem de merge)

`fase-0/limpeza-app` → `fase-0/app-base` → `fase-1/sessao-app` → `fase-2/catalogo-app` → `fase-4/carrinho-app` → `fase-3/moradas-e-checkout-app` → `fase-6/app-entregador` → `fase-8/notificacoes-app`

## Feito

| Fase | API | App |
|---|---|---|
| 0 | Repositório, qualidade (Pint, Larastan, Pest), formato de respostas e erros, `X-Request-Id`, saúde | Limpeza, base (Riverpod, go_router, Dio), duas apps com um só projecto |
| 1 | OTP por SMS (driver de desenvolvimento), registo, login, sessões, recuperação, conta, entregadores e aprovação | Sessão em armazenamento seguro, ecrãs de entrada |
| 2 | Parceiros, lojas, horários, categorias, menu, opções | Lista de lojas, menu, produto com opções |
| 3 | Moradas, zonas, regras de preço de entrega, cotação | Moradas, carrinho, resumo |
| 4 | Pedidos (máquina de estados, idempotência, expiração), fila do parceiro | Finalizar pedido, acompanhar pedido |
| 5 | Pagamentos (contrato, `FakeGateway`, numerário), webhooks idempotentes, reembolsos, razão financeiro imutável, controlo de numerário | — |
| 6 | Entregas, ofertas, presença e posições, concorrência testada, código de entrega, ganhos, numerário | App do entregador completa, acompanhar entrega, registo e documentos |
| 7 | Configurações, monitor, intervenções, liquidações, relatórios, indicadores, suporte (em API) | — |
| 8 | Dispositivos, notificações por evento (fila), central de notificações, avaliações | Avaliar, pedir ajuda, central de notificações, média nas lojas |
| 9 | Teste de ponta a ponta, revisão de segurança (rotas, cabeçalhos, CORS), `preventLazyLoading`, manuais e políticas em rascunho | — |

## Ficou de fora e porquê

| Item | Motivo |
|---|---|
| Painéis Filament (2.4–2.6, 3.4, 3.8, 4.7/4.8, 6.4, 7.x interface) | O painel `/admin` já existe (1.8): acesso da equipa, utilizadores, entregadores, pedidos, pagamentos, liquidações e pedidos de ajuda, só leitura excepto suspender/reactivar e aprovar/rejeitar. O `/parceiro` já existe (2.5): multi-loja, dados da loja, horário, pausar pedidos e fila de pedidos; falta o catálogo (2.6). As acções de dinheiro ainda não. Tudo o que os painéis fariam está exposto como endpoints `/admin/*` e `/partner/*`, com permissões e testes; os painéis serão só interface por cima. |
| Adaptador M-Pesa real (5.4) e pagar com M-Pesa na app (5.10) | O fornecedor de pagamentos ainda não foi escolhido (decisão do dono). Existe o contrato `PaymentGateway`, um fornecedor simulado e numerário. |
| Fornecedor de SMS | Idem: só há driver de desenvolvimento. O real entra como outro driver. |
| Push real (FCM) e `firebase_messaging` na app (8.4) | Precisa de projecto Firebase e credenciais. O envio está atrás do contrato `PushSender` (drivers `log` e `array`); o registo de dispositivos e as notificações na base de dados já funcionam. |
| Ecrã de mapa para escolher a morada (3.7) | Fornecedor de mapas por escolher. A morada usa bairro e ponto de referência. |
| Staging, deploy, backups, monitorização, Google Play (9.4–9.7, 9.9) | Dependem de fornecedor de alojamento e de contas que só o dono pode criar. Os requisitos estão em `10_OPERATIONS_AND_DEPLOYMENT.md`. |
| Estados de pedido por cada passo do entregador (6.7) | O plano falava em actualizar o pedido em cada passo; o pedido não tem esses estados, por isso o estado do pedido não muda, e a entrega regista cada passo. |
| Foto na entrega falhada, validade do código de entrega | Opcionais; ficam para depois do piloto. |

## Decisões tomadas que o dono deve confirmar

- O código de entrega fica **cifrado** (não em hash), porque o cliente tem de o ver na app. Tem 4 dígitos, 5 tentativas e bloqueio pela equipa.
- Valores comerciais (comissão, tarifas, limite de numerário, prazos) são configuração, nunca constantes. Nada foi fixado por nós.
- Liquidações: semana de segunda a domingo (Africa/Maputo); o numerário que o entregador ainda tem desconta-se do que lhe é devido.
- Pacotes novos na app, além dos do plano: `flutter_secure_storage`, `shared_preferences`, `geolocator`, `url_launcher`, `image_picker`.

## O que tem de ser corrido fora deste ambiente

Neste ambiente o Flutter não existe e o `pub.dev` está bloqueado, por isso **`flutter analyze` e `flutter test` NÃO CORRERAM** em nenhum commit da app (o código foi escrito sem compilador). O Docker, o `composer audit` e o CI do GitHub também não correram.

1. API: `composer install`, `composer validate`, `composer check` (nesta máquina foram 710 testes a passar, Pint e Larastan sem erros, contra PostgreSQL 16). O `composer.lock` foi escrito à mão: se o `composer install` reclamar, correr `composer update spatie/laravel-permission` e fazer commit do lock.
2. App: `flutter pub get` (e fazer commit do `pubspec.lock` gerado), `flutter analyze`, `flutter test`. Esperar alguns erros de compilação e de testes: nunca foram compilados.
3. Correr as migrações na vossa base de dados (nunca foram corridas fora da base de testes descartável).
4. Rever em staging: Termos e Privacidade (`17_MANUAIS_E_POLITICAS.md`) com um jurista.
