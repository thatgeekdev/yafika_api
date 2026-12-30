<?php

/*
|--------------------------------------------------------------------------
| CORS
|--------------------------------------------------------------------------
|
| As apps móveis não usam CORS. Por omissão nenhum site de browser pode chamar
| a API; os painéis (mesmo domínio) não precisam de entrada aqui. Para abrir uma
| origem, liste-a em CORS_ALLOWED_ORIGINS, separada por vírgulas.
|
| O `flutter run -d chrome` usa uma porta aleatória em localhost. Para testes,
| CORS_ALLOWED_ORIGIN_PATTERNS aceita expressões regulares (separadas por
| vírgulas), por exemplo #^http://localhost:\d+$#. Só para ambientes de teste.
|
*/

return [

    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))))),

    'allowed_origins_patterns' => array_values(array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGIN_PATTERNS', ''))))),

    'allowed_headers' => ['Authorization', 'Content-Type', 'Accept', 'Idempotency-Key', 'X-Request-Id'],

    'exposed_headers' => ['X-Request-Id'],

    'max_age' => 600,

    'supports_credentials' => false,

];
