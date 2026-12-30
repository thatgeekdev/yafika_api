# Yafika API

Backend da **Yafika Delivery Market** — marketplace de entregas na Beira, Moçambique. *Fast. Reliable. Delivered.*

Serve a API REST (`/api/v1`) usada pelas apps do cliente e do entregador e, mais tarde, os painéis web do parceiro e da administração.

| Repositório | Conteúdo |
| --- | --- |
| `thatgeekdev/yafika_api` (este) | Laravel 13: API, regras de negócio, base de dados, painéis |
| `thatgeekdev/yafika_delivery` | Flutter: app do cliente e app do entregador |

## Requisitos

- PHP 8.3 ou superior, com as extensões `pdo_pgsql`, `mbstring` e `intl`
- Composer 2
- PostgreSQL 16 ou 17 (Laragon ou Docker)

## Arranque rápido

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
```

A API fica em <http://localhost:8000>.

## Documentação

| Documento | Para quê |
| --- | --- |
| `docs/16_PLANO_MVP.md` | Plano do MVP por fases e commits — a referência do trabalho |
| `docs/00_PROJECT_BRIEF.md` a `docs/15_GLOSSARY.md` | Contexto do produto, regras de negócio, arquitectura, segurança, pagamentos |
| `docs/12_DECISION_REGISTER.md` | Decisões de negócio por tomar |
| `CLAUDE.md` | Regras para agentes de código que trabalhem no repositório |

## Branches e commits

- `main`: versão estável. `develop`: integração.
- Cada trabalho numa branch a partir de `develop` (ex.: `fase-1/autenticacao`), com pull request para `develop`.
- Mensagens no formato `tipo(âmbito): descrição` — por exemplo `feat(api): criar endpoint de cotação`.
