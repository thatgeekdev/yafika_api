# Hospedar a API para testes (Laravel Cloud)

Este guia põe a API num ambiente **de teste** na internet, para testar as apps com um APK em poucos telemóveis. Não é um guia de produção: o M-Pesa e o SMS reais ainda não estão escolhidos e os documentos dos entregadores não ficam guardados de forma duradoura.

O fornecedor escolhido para esta fase é o **Laravel Cloud** (plano Starter). Os preços e os nomes dos botões mudam; confirma-os no painel antes de pagar.

## 1. Regras desta fase

- **Só dados fictícios.** Nada de bilhetes de identidade nem fotografias de pessoas reais.
- **`APP_ENV=staging`**, nunca `production`. Nesta branch os seeders de demonstração já não recusam correr em produção; o `SMS_DRIVER=log` e o `fixed` continuam a recusar. **Com seeders de demonstração a correr, as contas de teste existem com a `DEMO_PASSWORD`: define sempre uma forte e nunca uses estes seeders numa base com utilizadores reais.**
- **Contas de demonstração, sem registo.** Com `SMS_DRIVER=log`, o código de verificação só aparece no ficheiro de log do servidor, e quem testa não o recebe. Por isso, no servidor de testes usa `SMS_DRIVER=fixed`: não envia SMS e o código é sempre o de `OTP_FIXED_CODE` (por omissão `123456`), por isso quem testa também consegue criar contas novas. O driver recusa-se a correr fora de `local` e `staging`.

## 2. Criar a aplicação

1. Em `cloud.laravel.com`, cria a conta e escolhe o plano Starter.
2. Liga o repositório `thatgeekdev/yafika_api` e escolhe a branch a publicar (a de `develop` depois dos merges).
3. Cria uma base de dados PostgreSQL e liga-a à aplicação.
4. Confirma que a aplicação tem **o agendador** e **um processo de fila** ligados. A API precisa deles para expirar pedidos, reconciliar pagamentos, expirar ofertas de entrega e enviar notificações.

## 3. Variáveis de ambiente

Define no painel (os valores de `DB_*` vêm da base de dados criada no passo anterior):

```
APP_NAME=Yafika
APP_ENV=staging
APP_DEBUG=false
APP_KEY=              # gerado com: php artisan key:generate --show (corres no teu computador)
APP_URL=https://O-ENDERECO-DA-APP
APP_LOCALE=pt
APP_DISPLAY_TIMEZONE=Africa/Maputo

QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database
LOG_CHANNEL=stack
LOG_LEVEL=info

SMS_DRIVER=fixed
OTP_FIXED_CODE=123456
PUSH_DRIVER=log
PAYMENTS_MPESA_DRIVER=fake

DEMO_PASSWORD=        # escolhe uma palavra-passe forte, só tua
```

`DEMO_PASSWORD` é obrigatória nesta fase: as contas de operador e de admin de demonstração vão existir na internet, e a palavra-passe `Teste12345` está escrita nos nossos documentos.

## 4. Preparar a base de dados (corres tu)

Na consola da aplicação, por esta ordem:

```bash
php artisan migrate --force
php artisan db:seed --class=RolesAndPermissionsSeeder --force
php artisan db:seed --class=CitySeeder --force
php artisan db:seed --class=CategorySeeder --force
php artisan db:seed --class=DemoOperationsSeeder --force
```

Não uses `php artisan db:seed` sem `--class`. O `DatabaseSeeder` cria um cliente com a palavra-passe `password`.

## 5. Verificar

1. Abre `https://O-ENDERECO-DA-APP/api/v1/health` no browser. Tem de responder.
2. Importa a colecção do Postman (`docs/postman/`), muda `base_url` para o endereço publicado e corre "Entrar" com a conta de cliente.

## 5.1 Contas de teste

Criadas por `DemoUsersSeeder` (corre dentro de `DemoOperationsSeeder`; repetir é seguro). Todas usam a palavra-passe de `DEMO_PASSWORD`.

| Conta | Entra com | Para testar |
|---|---|---|
| Cliente de Teste | `+258840000001` (app) | pedidos normais |
| Cliente Dois | `+258840000006` (app) | segundo cliente |
| Cliente Suspenso | `+258840000007` | login recusado |
| Cliente Por Verificar | `+258840000012` | número ainda não verificado |
| Operador de Teste | `operador@yafika.test` (`/admin`) | aprovar entregadores, pedidos |
| Admin de Teste | `admin@yafika.test` (`/admin`) | suspender contas, tudo |
| Parceiro de Teste | `parceiro@yafika.test` (`/parceiro`) | dono, várias lojas |
| Funcionário de Loja | `funcionario@yafika.test` (`/parceiro`) | só a primeira loja |
| Entregador de Teste | `+258840000005` (app) | aprovado, pode receber entregas |
| Entregador Pendente | `+258840000010` | aparece em `/admin` para aprovar |
| Entregador Rejeitado | `+258840000011` | candidatura recusada |

## 6. Limites conhecidos

- **Documentos dos entregadores:** o disco `documents` é local. Num ambiente que recria o servidor a cada publicação, os ficheiros perdem-se. Para testes com ficheiros fictícios isto não tem importância; antes de haver dados reais, passa a usar armazenamento S3 compatível (`DOCUMENTS_DISK`).
- **M-Pesa e SMS:** continuam simulados até serem escolhidos os fornecedores.
- **Painel `/admin`** (Filament): corre nesta mesma aplicação, em `https://O-ENDERECO-DA-APP/admin`. Entra-se com e-mail e palavra-passe; só contas `operador` e `admin` activas entram. Depois dos seeders, as contas de teste são `operador@yafika.test` e `admin@yafika.test`, com a palavra-passe definida em `DEMO_PASSWORD` (usa uma forte). O painel **`/parceiro`** (lojas) também corre aqui: entra com `parceiro@yafika.test` e escolhe a loja; mostra os dados da loja, o horário, o botão de pausar pedidos e a fila de pedidos.

## 7. Depois

Para instalar as apps nos telemóveis, ver `docs/APK_DE_TESTE.md` no repositório da app.

## SMS reais com o eSMS Africa

Em vez do código fixo, o servidor pode enviar SMS verdadeiros pelo eSMS Africa (https://sms.esmsafrica.io). Variáveis de ambiente:

```
SMS_DRIVER=esms
ESMS_API_KEY=esms_test_...   # chave em Developers > API Keys; nunca no repositório
ESMS_SENDER_ID=              # só depois de o remetente estar aprovado
```

- Chave `esms_test_`: não envia SMS nem gasta saldo; serve para confirmar que a ligação funciona. Para o cliente receber o código no telemóvel é preciso uma chave `esms_live_`.
- Sem `ESMS_SENDER_ID`, a mensagem sai com o remetente por omissão do fornecedor. Um remetente próprio ("Yafika") tem de ser registado junto dos operadores, o que pode demorar.
- Se o fornecedor recusar o envio (saldo, remetente não aprovado, limite), a API regista só o código de erro, sem número nem texto, e o pedido falha.
- Este driver pode correr em produção. `fixed` e `log` continuam a recusar-se.

## SMS reais com a MozeSMS

```
SMS_DRIVER=mozesms
MOZESMS_API_KEY=...        # painel da MozeSMS; nunca no repositório
MOZESMS_API_SECRET=...
MOZESMS_SENDER_ID=         # vazio = remetente por omissão da conta
```

- Cada pedido vai para `POST https://api.mozesms.com/sms/send`, com os cabeçalhos `X-API-Key` e `X-API-Secret`. O número segue com o indicativo e sem `+` (ex.: `258841234567`).
- Cada SMS tem até 160 caracteres. A mensagem do código é curta e cabe num só.
- Um remetente próprio (`MOZESMS_SENDER_ID`) tem de estar aprovado pela MozeSMS; até lá, deixa vazio.
- Se a MozeSMS recusar o envio (créditos, limite, parâmetros), a API regista só o estado HTTP, sem número nem texto, e o pedido falha.
- Este driver pode correr em produção. `fixed` e `log` continuam a recusar-se.
