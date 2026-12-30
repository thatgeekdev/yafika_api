# Yafika API — instruções para agentes de código

Backend da Yafika Delivery Market, marketplace de entregas para a Beira, Moçambique ("Fast. Reliable. Delivered."). Laravel 13: API REST `/api/v1` para as apps e, mais tarde, painéis Filament (`/admin` e `/parceiro`).

A app Flutter (cliente e entregador) está noutro repositório: `thatgeekdev/yafika_delivery`.

O projecto começou do zero em Dezembro de 2026. **O plano de trabalho é `docs/16_PLANO_MVP.md`**: cada linha das tabelas é um commit (ex.: "commit 4.3"). Implementa um commit de cada vez, pela ordem do plano.

## Aprovação e autoria (obrigatório)

- **Nada é escrito no repositório sem aprovação explícita do dono do projecto.** Antes de cada commit: explicar o que vai ser feito e porquê, e esperar o "sim". Depois de implementar: mostrar o diff e os resultados dos testes, e pedir autorização antes do commit e antes do push.
- O push vai sempre para uma branch de trabalho criada a partir de `develop` (ex.: `fase-1/autenticacao`). Nunca para `main` nem `develop` directamente. O merge é feito pelo dono, por pull request.
- **Autoria:** commits, mensagens e pull requests ficam em nome do dono do projecto. Não acrescentar linhas `Co-Authored-By`, assinaturas, links de sessão nem menções a ferramentas de IA em commits, pull requests ou ficheiros.
- **Base de dados:** alterações só por migrações. Nunca ligar a bases de dados de desenvolvimento ou produção do dono; as migrações são corridas por ele.

## Comandos

```bash
php artisan serve
php artisan test
```

(A partir do commit 0.5 do plano: `composer test`, `composer lint`, `composer analyse` e `composer check`.)

## Como trabalhar em cada commit

1. Ler a linha do plano e os documentos de `docs/` relevantes.
2. Confirmar que a decisão de negócio necessária está tomada (`docs/12_DECISION_REGISTER.md`). Se não estiver, implementar a parte neutra e deixar o valor configurável, nunca inventado.
3. Implementar a menor alteração que cumpre a coluna "Pronto quando".
4. Escrever ou actualizar os testes.
5. Correr formatação, análise estática e testes.
6. Rever o diff: sem segredos, sem dados pessoais em logs, sem migrações destrutivas.
7. Commit no formato `tipo(âmbito): descrição` (tipos: `feat`, `fix`, `test`, `refactor`, `chore`, `docs`, `ci`; âmbitos: `api`, `db`, `admin`, `parceiro`, `infra`).

Não declarar um commit pronto se os testes não correram. Distinguir PASS, FAIL e NOT RUN.

## Regras de engenharia (obrigatórias)

- **O backend é a autoridade** para preços, totais, comissões, permissões e estados. Nunca confiar em valores enviados pela app.
- **Dinheiro** em centavos inteiros (`bigint`, sufixo `_minor`) com coluna `currency` (MZN). Nunca `float`.
- **Datas** em UTC na base de dados; apresentação em `Africa/Maputo`; ISO 8601 com fuso na API.
- **Estados separados**: pedido, pagamento e entrega têm cada um o seu campo e o seu histórico.
- **Transacções** em operações que mexem em pedido + pagamento + entrega + razão financeiro.
- **Idempotência**: criar pedido e criar pagamento exigem o cabeçalho `Idempotency-Key`; callbacks de pagamento são deduplicados.
- **Integridade na base de dados**: chaves estrangeiras, restrições únicas e `CHECK` onde fizer sentido.
- **Autorização** por Policies em todos os recursos; papéis com spatie/laravel-permission.
- **Registos financeiros** nunca são editados nem apagados: corrigem-se com lançamentos compensatórios.
- **Segredos e dados pessoais**: nunca em código, logs, mensagens de erro ou documentação. Não guardar dados de cartão.
- **Formato da API**: sucesso `{ "data": ..., "meta": ... }`; erro `{ "error": { "code", "message", "details" } }`; cabeçalho `X-Request-Id` em todas as respostas.
- Código simples e testável. Sem microserviços, event sourcing ou infra-estrutura complexa sem necessidade demonstrada.

## Proibido sem autorização explícita

`migrate:fresh`, `db:wipe`, `schema:drop`, apagar dados, `git push --force`, actualizações major de dependências, instalar pacotes novos, escolher fornecedores (pagamentos, SMS, mapas, hosting) ou fixar valores comerciais (comissão, tarifas, cancelamentos).

## Regras de negócio

Ver `docs/04_BUSINESS_RULES.md` e as decisões assumidas para o MVP na secção "Decisões assumidas para avançar" de `docs/16_PLANO_MVP.md`. Tudo o que é valor comercial é configurável no painel, nunca constante no código.
