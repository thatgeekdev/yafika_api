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

## 5. Parceiros e lojas

Tudo em `/admin`, pelo administrador.

1. **O parceiro cria conta na app Yafika** (telefone, SMS e palavra-passe), como qualquer cliente.
2. Em **Pessoas → Utilizadores**, define o **e-mail** dessa conta. O e-mail e a palavra-passe da app são o login de `/parceiro`.
3. Em **Pessoas → Parceiros → Novo parceiro**: nome da empresa, NUIT, estado "Activo". A comissão fica vazia até haver acordo comercial.
4. Em **Pessoas → Lojas → Nova loja**: parceiro, cidade, nome, morada, latitude e longitude (clica com o botão direito na loja no Google Maps), categorias, e marca "Publicada". Sem coordenadas a loja não pode ser publicada, porque o preço da entrega depende delas.
5. Na página da loja, em **Quem gere esta loja → Adicionar pessoa**: o telefone da conta do passo 1, papel "Dono". A conta recebe o papel de parceiro e já pode entrar em `/parceiro`.

O parceiro entra em `/parceiro`, pode mudar a palavra-passe no seu perfil e define o horário da loja. Uma loja só aparece aos clientes se estiver publicada, o parceiro estiver activo e a cidade estiver activa.

## 6. Catálogo da loja (feito pelo parceiro em `/parceiro`)

1. **Secções do menu:** cria as secções (Pratos, Bebidas…). É por elas que o cliente navega.
2. **Produtos → Novo produto:** nome, preço em meticais (por exemplo 350 ou 350,50), secção, descrição e ordem. Depois de criar, o ecrã abre o produto para juntar **opções** (tamanho, extras): cada grupo diz quantas escolhas o cliente tem de fazer (mínimo e máximo) e cada opção pode somar um acréscimo ao preço.
3. **Marcar esgotado:** o botão na lista de produtos tira o produto da compra na app de imediato; "Voltar a disponível" repõe-no.
4. Os funcionários criam e editam; só o dono apaga produtos.

**Fotos.** As fotos (perfil dos clientes e entregadores, logótipos das lojas e fotos de produtos) ficam **na base de dados**, já reduzidas (máximo de 1024 px nos produtos, 512 px nos logótipos e nas fotos de perfil, em WebP e sem metadados). Não precisas de S3 nem de outro disco. Servem-se em `/media/{id}/{hash}`, com cache de um ano (a foto nova tem endereço novo). Aceita JPEG, PNG e WebP até 5 MB. O parceiro envia a foto do produto em Produtos e o logótipo em Dados da loja. **Depois do deploy:** `php artisan migrate` (cria `media_files` e `users.avatar_path`). `MEDIA_UPLOADS` deixou de existir; `MEDIA_DISK` só serve para fotos antigas. Um volume grande de fotos faz crescer a base de dados: cada foto ocupa cerca de 20 a 80 KB.

## 7. Despacho de entregas (`/admin` → Operação → Despacho)

Quando um pedido fica pronto e pago/confirmado, a entrega aparece em **Por atribuir** (o menu mostra o número de entregas à espera).

No topo há o resumo: por atribuir (e quantas atrasadas), ofertas pendentes, entregas em curso, entregadores livres e ocupados.

**Por atribuir.** Cada entrega é um cartão com uma barra de urgência: verde até 5 min de espera, amarelo a partir de 5 min ("a ficar tarde") e vermelho a partir de 10 min ("atrasada"). O cartão mostra:

- o estado do pedido (se já está pronto para recolha), a forma de pagamento (em numerário, o valor a cobrar), a distância e o ganho do entregador;
- a morada da loja (levantar) e o bairro e ponto de referência do cliente (entregar);
- os **4 entregadores livres mais próximos da loja**, com a distância, a avaliação média, as entregas de hoje e o numerário que têm nas mãos. O primeiro (★) é o mais próximo. Se a entrega é em numerário e ele já está no limite, aparece o aviso e o botão fica desactivado; perto do limite (80 %) aparece um aviso amarelo;
- um **esquema** (não é um mapa de ruas, não usa nenhum fornecedor de mapas): quadrado vinho = loja, triângulo dourado = cliente, círculos verdes = entregadores, a posição relativa certa e a largura aproximada em km. Sem coordenadas da loja o esquema não aparece.

1. Carrega em **Oferecer** no entregador escolhido. Os restantes (além dos 4 primeiros) estão numa lista "Outro entregador…".
2. O entregador recebe a oferta na app e tem o tempo configurado nas definições para aceitar.
3. A entrega passa para **Oferta enviada**, com a hora e os segundos que faltam para expirar. Se ele recusar ou o tempo acabar, volta a **Por atribuir**.

**Em curso.** As entregas já aceites, com o entregador, o tempo desde a atribuição e uma barra de 4 etapas: a caminho da loja → na loja → a caminho do cliente → chegou ao cliente.

A página actualiza sozinha a cada 10 segundos. Perfis com a permissão `deliveries.dispatch` (admin e operador). A notificação ao entregador é registada no sistema; o alerta push no telemóvel só existirá quando se configurar o FCM. As regras de oferta não mudaram (um entregador só recebe uma oferta de cada vez, aprovado, online e livre). Sem migrações nem pacotes novos.

## 8. Pagamento directo e comprovativos

O cliente escolhe **Pagar à loja (M-Pesa) e a entrega em numerário**. São dois pagamentos separados, e a Yafika não recebe nem guarda este dinheiro:

| Parte | Quem paga a quem | Como | Quando |
|---|---|---|---|
| Produtos | Cliente → loja | M-Pesa para o número da loja | Antes de a loja aceitar e preparar |
| Entrega | Cliente → entregador | Numerário | Na entrega, ao dar o código |

**Antes de lançar (obrigatório).** Cada loja tem de ter o **Número M-Pesa para receber** (e o nome na conta) preenchido: o parceiro fá-lo em `/parceiro` → Perfil da loja, ou o administrador em `/admin` → Lojas. Sem número, a app não deixa escolher este pagamento nessa loja. Corre `php artisan migrate` no deploy (cria as tabelas de pagamentos e comprovativos e os campos M-Pesa da loja).

**Fluxo.**
1. O cliente faz o pedido e a app mostra o número M-Pesa da loja e o valor dos produtos.
2. O cliente paga no seu M-Pesa e escreve a referência da transacção na app.
3. A loja, em `/parceiro` → Pedidos, abre o pedido, confere o seu M-Pesa e carrega em **Recebi o pagamento** (ou **Não recebi**, e o cliente corrige a referência). Só depois de confirmar é que o botão **Aceitar** funciona.
4. Ao confirmar, é emitido o comprovativo dos produtos. O cliente já não consegue cancelar sozinho: a devolução, se for preciso, combina-se com a loja, que recebeu o dinheiro.
5. O entregador vê "Cobrar ao cliente: só a entrega". Ao concluir a entrega com o código, o pagamento da entrega fica confirmado e é emitido o comprovativo da entrega.

**Comprovativos.** Cada pagamento tem um número único (`YF-2026-000001`), com quem pagou, quem recebeu, valor, forma de pagamento e referência. Não se editam nem se apagam. Abrem-se, imprimem-se ou guardam-se em PDF a partir de:
- `/admin` → Operação → **Comprovativos** (pesquisa por número, pedido, cliente ou referência) e no pedido;
- `/parceiro` → Pedidos → o pedido;
- app do cliente, no detalhe do pedido.

Os endereços de comprovativo são temporários (expiram) e assinados: abre-se sempre a partir do painel ou da app.

**Comissões.** Neste modo o dinheiro não passa pela Yafika, por isso estes pedidos ficam **fora das liquidações** semanais (nada se paga à loja nem ao entregador). A comissão fica registada no pedido e a Yafika cobra-a à loja: ver a secção seguinte.

### 8.1. Comissões a receber das lojas

Nos pedidos de pagamento directo a loja fica com o dinheiro todo dos produtos, por isso **deve a comissão à Yafika**. Só geram comissão os pedidos directos **concluídos** e não anulados no razão (recusados e cancelados não devem nada). A comissão é a que ficou gravada em cada pedido; mudar a percentagem do parceiro depois não altera pedidos antigos.

- `/admin` → Dinheiro → **Comissões a receber** (só administrador): por loja, os pedidos, as vendas de produtos, a comissão devida, o recebido e o **saldo em aberto**. O filtro de período (datas de Maputo) muda o devido e o recebido; o saldo em aberto é sempre o de sempre. Exporta para CSV (abre no Excel).
- **Registar recebimento:** quando a loja paga a comissão (M-Pesa, transferência ou numerário), regista-se o valor, a data e a referência. Não deixa passar do saldo em aberto nem repetir a mesma referência na mesma loja. Pode ser pago em partes.
- **Estornar recebimento:** só para registos feitos por engano. Cria um estorno novo que aponta para o original; nada se edita nem se apaga (a base de dados recusa).
- `/parceiro` → **Comissões** (só o dono da loja, só leitura): o que deve, o que já pagou e os pedidos que geraram a comissão.

**Depois de fazer deploy:** `php artisan migrate` (cria a tabela `commission_payments`). Não há valores comerciais novos: usa as comissões já definidas por parceiro. Os recebimentos não passam pelo razão dos pedidos; têm a sua tabela e ficam no registo de auditoria.

### 8.2 Dashboards (BI) do administrador, do parceiro e da loja

Três páginas iniciais, todas com o mesmo filtro de **período** (Hoje, 7 dias, 30 dias, Este mês, Mês passado ou datas livres, no máximo um ano). Os dias contam-se em Maputo. Cada número vem comparado com o **período anterior do mesmo tamanho** (verde melhora, vermelho piora; nos cancelamentos e tempos, descer é bom). Os cálculos são feitos na base de dados e ficam 60 segundos em cache; o botão **Exportar (CSV)** descarrega o resumo, o dia a dia e as lojas (abre no Excel).

- **`/admin` → Painel** (quem tem permissão de monitorizar pedidos). *Agora mesmo*: entregas por atribuir (e quantas esperam há mais de 10 min), pedidos em curso, entregadores online, reclamações abertas e o numerário com entregadores. *Período*: pedidos, vendas, **receita da Yafika** (comissão mais a parte da Yafika na taxa de entrega, só em pedidos concluídos), ticket médio, cancelados e recusados, tempo até à entrega, clientes novos e avaliação. *Dinheiro*: comissões a receber das lojas e liquidações por pagar. Gráficos: pedidos e vendas por dia, horas de pico, estado dos pedidos, pagamento directo/numerário, clientes novos, lojas e bairros que mais vendem, reclamações por tipo. Tabelas: lojas e entregadores com mais movimento. O **operador não vê receita, comissões nem liquidações** (só quem tem a permissão de liquidações).
- **`/parceiro` → Início** (cada loja). *O que fazer já*: pedidos por aceitar, pagamentos por confirmar e pedidos em preparação. Depois os números do período, gráficos, produtos mais vendidos e produtos à venda que não venderam. O **funcionário não vê comissões**; só o dono.
- **`/parceiro` → Visão geral** (só donos): todas as lojas de que é dono, juntas ou uma a uma, com a tabela lado a lado e a comissão por pagar à Yafika.

Leituras úteis: *tempo de preparação* vai da aceitação a "pronto"; *tempo até à entrega* vai do pedido à entrega; *cliente novo* é quem fez o primeiro pedido no período; *cancelados e recusados* é a parte dos pedidos já fechados que não chegou a ser entregue. Sem migrações novas e sem pacotes novos.

### 8.3 Revisão dos painéis: valores, tabelas e horários

- **Totais a 0,00 MT:** as listas e vistas de pedidos, pagamentos, comprovativos, liquidações e reclamações mostravam zero porque o Filament só entrega o valor a funções cujo parâmetro se chama `$state`. Corrigido em todos os painéis; um teste percorre `app/Filament` e falha se voltar a aparecer um parâmetro com outro nome.
- **Pedidos:** a lista tem número, loja, cliente, estado, **pagamento** (loja: à espera, por confirmar, confirmado, não encontrado), **produtos (para a loja)**, **entrega (para o entregador)** e **total**. A vista separa o que o cliente paga à loja (M-Pesa) e ao entregador (numerário), a tabela de pagamentos com comprovativos, os itens e a repartição (comissão, parte da loja, do entregador e da Yafika). O operador não vê a comissão nem a parte da Yafika; o funcionário da loja só vê os produtos.
- **Liquidações:** a vista mostra uma tabela por conta (pedidos, vendas, comissão, bruto, numerário descontado e a pagar) com totais.
- **Dashboards:** novas tabelas *Indicadores do período* (período, anterior e variação), *Dinheiro por forma de pagamento* (produtos para as lojas, entregas para os entregadores, comissão e parte da Yafika na entrega) e *Movimento por dia*. O dono da loja vê comissão e o que fica consigo; o funcionário só os produtos.
- **Estilos:** os painéis não têm tema compilado, por isso as páginas próprias (despacho, comissões, dashboards) usam o ficheiro `resources/views/filament/partials/yafika-styles.blade.php`, carregado no `<head>` dos dois painéis. Não há passo de build.
- **Horário da loja:** o campo de hora convertia de Maputo para UTC ao gravar, e a loja abria 2 horas antes do que o dono escrevia. Passa a gravar a hora tal como escrita. Criar um horário no painel da loja também falhava por falta da loja; corrigido. **Horários gravados antes desta correcção por este ecrã ficaram 2 horas adiantados: o dono deve abrir *Horário* e confirmar as horas.**
- **Telefone da loja:** no perfil da loja é validado e guardado em formato +258, em vez de rebentar na base de dados.

## 9. O que ainda não está pronto para produção

- **Pagamentos electrónicos (M-Pesa):** o fornecedor ainda não foi escolhido. Com `PAYMENTS_MPESA_DRIVER` vazio, os métodos electrónicos ficam indisponíveis. Não uses `fake` em produção.
- **Documentos dos entregadores:** ficam no disco local do servidor. Em Laravel Cloud, esse disco não é duradouro: liga um bucket de objectos (`FILESYSTEM_DISK=s3` e as variáveis `AWS_*` do bucket) antes de aprovares entregadores.
- **Push (FCM):** `PUSH_DRIVER=log` só regista. As notificações push ainda não chegam ao telemóvel.
- **Valores comerciais** (comissão, cancelamentos): configura-os antes de abrir ao público. A tarifa de entrega e a zona estão no ponto 4.
- **Textos legais:** revê `/privacidade` e `/termos` com um profissional antes do lançamento.
