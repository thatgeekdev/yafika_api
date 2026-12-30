# Testar a API antes do merge

Este guia serve para validar cada branch no teu computador antes de fazeres o merge do pull request.

## 1. Preparar (uma vez)

```bash
composer install
cp .env.example .env
php artisan key:generate
```

No `.env`, aponta para uma base de dados PostgreSQL **de teste** (nunca a de produção) e define:

```
APP_ENV=local
SMS_DRIVER=log
PUSH_DRIVER=log
PAYMENTS_MPESA_DRIVER=fake   # só para testar M-Pesa simulado; o real ainda não foi escolhido
```

## 2. Por cada branch

```bash
git fetch origin
git checkout fase-X/nome-da-branch
composer install
php artisan migrate        # corres tu, na tua base de dados de teste
composer check             # Pint + Larastan + testes; tem de passar
```

As branches estão empilhadas (cada uma parte da anterior). Testa-as pela ordem do plano e faz o merge da mais antiga primeiro; as seguintes passam a mostrar só as suas diferenças.

Se `composer check` falhar, não faças o merge: abre o resultado e diz-me qual foi o teste.

## 3. Teste manual com o Postman

```bash
php artisan db:seed --class=DemoOperationsSeeder   # só local/staging; recusa-se a correr em produção
php artisan serve --port=8000
```

No Postman: **Import** → `docs/postman/Yafika-API.postman_collection.json` e `docs/postman/Yafika-Local.postman_environment.json`. Escolhe o ambiente **Yafika Local**.

Contas de demonstração (palavra-passe `Teste12345`, ou o valor de `DEMO_PASSWORD`):

| Perfil | Telefone |
|---|---|
| Cliente | +258840000001 |
| Operador | +258840000002 |
| Admin | +258840000003 |
| Parceiro (Sabores do Chaimite) | +258840000004 |
| Entregador (aprovado) | +258840000005 |

A pasta **A. Fluxo completo** corre-se inteira no Collection Runner: faz login dos cinco perfis, cria morada, cotação e pedido em numerário, e leva-o até à entrega com código, avaliação e pedido de ajuda. Cada passo tem testes que falham a vermelho se o estado esperado não for atingido. As outras pastas são pedidos soltos por perfil.

Notas:

- Cada execução cria um pedido novo. Para recomeçar do zero, recria a base de dados de teste.
- O código SMS (registo e recuperação) fica em `storage/logs/sms.log`.
- Pedidos com M-Pesa só funcionam com `PAYMENTS_MPESA_DRIVER=fake`; sem isso devolvem `payment_method_unavailable`.
- Liquidações só geram linhas para semanas (segunda a domingo) já terminadas e com entregas concluídas; senão devolvem `nothing_to_settle`.
- Os reembolsos e a remessa de numerário precisam de um pagamento/numerário existentes; as variáveis `payment_id` e `courier_user_id` preenchem-se a partir do fluxo.

## 4. A app Flutter

```bash
flutter pub get          # gera o pubspec.lock; faz commit dele
flutter analyze
flutter test
flutter run -t lib/main_cliente.dart --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1
flutter run -t lib/main_entregador.dart --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1
```

`10.0.2.2` é o endereço do teu computador visto pelo emulador Android. Num telemóvel real usa o IP da máquina na rede local. Usa as mesmas contas de demonstração.
