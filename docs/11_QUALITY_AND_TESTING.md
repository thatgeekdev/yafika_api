# 11 — Qualidade, testes e critérios de aceitação

## 1. Estratégia

Combinar testes unitários para regras isoladas, testes de integração para persistência/serviços e testes ponta-a-ponta para fluxos críticos Flutter + API. Testes devem cobrir sucesso, falha, permissões, concorrência e repetição de requests.

## 2. Backend Laravel

### Unit tests

- cálculo de totais e arredondamentos;
- cálculo de comissão quando a regra for aprovada;
- cálculo de entrega quando a fórmula for aprovada;
- transições de estado;
- normalização de contactos;
- mapeamento de estados externos de pagamento.

### Feature/integration tests

- registo e login;
- token inválido/expirado/revogado;
- cliente não recebe papel privilegiado;
- conta inactiva/suspensa não opera;
- cliente só consulta os próprios pedidos;
- parceiro só consulta pedidos do seu âmbito;
- entregador só consulta tarefas atribuídas;
- validação de dados e erros 422;
- rate limiting;
- criação de pedido idempotente;
- stock e despacho sob concorrência;
- webhook válido/inválido/duplicado;
- transacções e reembolsos;
- registo de auditoria sem dados secretos.

## 3. Flutter

- testes unitários dos modelos, serialização e repositórios;
- testes de widgets para estados de carregamento/erro/vazio;
- teste de sessão: login, token expirado, logout;
- testes de navegação por perfil;
- integração dos fluxos cliente, parceiro e entregador;
- confirmação de que erros do backend são apresentados correctamente;
- teste em dispositivos/emuladores e versões suportadas.

## 4. Testes ponta-a-ponta prioritários

1. Cliente regista-se e autentica-se.
2. Cliente consulta parceiro e catálogo publicados.
3. Cliente cria endereço e obtém cotação.
4. Cliente cria pedido sem duplicação.
5. Parceiro autorizado recebe e actualiza o pedido.
6. Operações/sistema atribui entregador de acordo com regra aprovada.
7. Entregador executa recolha e entrega.
8. Código/prova de entrega é validado e não pode ser reutilizado.
9. Estado financeiro é consistente com a confirmação do provedor.
10. Admin autorizado consulta histórico e auditoria.

## 5. Critérios de qualidade para cada alteração

- requisito ligado a comportamento observável;
- migration compatível e testada;
- validação e autorização no backend;
- testes que falham antes e passam depois, quando aplicável;
- logs sem credenciais/dados sensíveis;
- erros tratados, sem exposição de stack trace;
- documentação e contrato Flutter actualizados;
- `git diff` revisto;
- nenhum segredo ou ficheiro local indevido commitado.

## 6. CI e ferramentas

Configurar pipeline adequado ao repositório para executar dependências, lint/format, análise estática e testes. Em Laravel, considerar Pint e PHPStan/Larastan se compatíveis. Em Flutter, usar `dart format`, `flutter analyze` e `flutter test`. Fixar versões/actions de CI de modo seguro e actualizar dependências por processo controlado.

## 7. Relatório de testes

O agente deve reportar os comandos executados e resultado (`PASS`, `FAIL`, `NOT RUN`), incluindo versão do runtime e limitações. Nunca dizer “todos os testes passaram” se apenas executou um subconjunto.
