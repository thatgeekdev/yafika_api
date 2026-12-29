# Deploy de produção

Lista para pôr a API em produção **sem dados de demonstração**. Os valores secretos entram só nas variáveis de ambiente do servidor, nunca no repositório.

## 1. Variáveis de ambiente

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://O-TEU-DOMINIO
APP_KEY=...                    # php artisan key:generate --show
DB_*                           # base de dados de produção
SMS_DRIVER=esms                # ou mozesms (ver abaixo); nunca fixed nem log
SUPPORT_EMAIL=...              # contacto das páginas /privacidade, /termos, /eliminar-conta
COMPANY_NAME="Yafika Delivery Market"
```

SMS, escolhe um:

```
SMS_DRIVER=esms                # ESMS_API_KEY=esms_live_...
SMS_DRIVER=mozesms             # MOZESMS_API_KEY=... MOZESMS_API_SECRET=...
```

Não definas `OTP_FIXED_CODE`, `CORS_ALLOWED_ORIGIN_PATTERNS` nem `DEMO_PASSWORD`. As apps Android não usam CORS. Com `APP_ENV=production`, `SMS_DRIVER=fixed` e `log` recusam-se a arrancar, e os dados de demonstração não correm.

## 2. Primeiro deploy

Corre as migrações e só os dados de referência, um a um:

```
php artisan migrate --force
php artisan db:seed --class=RolesAndPermissionsSeeder --force
php artisan db:seed --class=CitySeeder --force
php artisan db:seed --class=CategorySeeder --force
```

Nunca corras `php artisan db:seed` sem `--class`, nem `DemoOperationsSeeder`.

## 3. Primeira conta de administrador

```
php artisan staff:create admin "O Teu Nome" 84XXXXXXX o-teu@email.com
```

A palavra-passe (mínimo 12 caracteres) é pedida no terminal. Depois entras em `/admin`. Para um operador, usa `operador` em vez de `admin`.

## 4. Zona de entrega e tarifa (sem isto ninguém consegue fazer pedidos)

A API só aceita uma morada que esteja dentro de uma zona de entrega activa, e só calcula o preço com uma tarifa publicada. Em produção não existe nenhuma das duas até as criares.

**Zona.** Cria a zona inicial da Beira (rectângulo que cobre a cidade; podes afiná-la depois):

```
php artisan zone:create-beira
```

Para mudar o contorno, em `/admin` → **Zonas de entrega**: desenha a zona em geojson.io, escolhe Save → GeoJSON e cola o conteúdo. Cada ponto é `[longitude, latitude]`. O painel recusa contornos fora de Moçambique, com latitude e longitude trocadas, ou que se cruzam. Podes ter várias zonas por cidade (por exemplo, uma por bairro); desactiva em vez de apagar. Cada loja pode ainda ter um raio máximo.

**Tarifa.** Em `/admin` → **Tarifas de entrega** → Nova tarifa: preço = taxa base + (km × preço por km), nunca abaixo do mínimo nem acima do máximo. O factor de estrada (por exemplo 1,30) aumenta a distância em linha recta para aproximar o caminho real. A tarifa nasce como rascunho; ao publicar, o painel mostra exemplos de preço a 1, 3, 5 e 10 km para conferires. Uma tarifa publicada nunca se altera: para mudar preços usa **Nova versão**. Os pedidos já feitos mantêm o preço que tinham.

**Conferir.** Em `/admin` → **Testar entrega**: escolhe uma loja e as coordenadas de uma morada e vês se a Yafika entrega lá e quanto custa.

Os valores da tarifa são decisão comercial tua; o código não traz nenhum.

## 5. O que ainda não está pronto para produção

- **Pagamentos electrónicos (M-Pesa):** o fornecedor ainda não foi escolhido. Com `PAYMENTS_MPESA_DRIVER` vazio, os métodos electrónicos ficam indisponíveis. Não uses `fake` em produção.
- **Documentos dos entregadores:** ficam no disco local do servidor. Em Laravel Cloud, esse disco não é duradouro: liga um bucket de objectos (`FILESYSTEM_DISK=s3` e as variáveis `AWS_*` do bucket) antes de aprovares entregadores.
- **Push (FCM):** `PUSH_DRIVER=log` só regista. As notificações push ainda não chegam ao telemóvel.
- **Valores comerciais** (comissão, cancelamentos): configura-os antes de abrir ao público. A tarifa de entrega e a zona estão no ponto 4.
- **Textos legais:** revê `/privacidade` e `/termos` com um profissional antes do lançamento.
