<?php

function preflight(string $origin)
{
    return test()->call('OPTIONS', '/api/v1/auth/login', [], [], [], [
        'HTTP_ORIGIN' => $origin,
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type,x-request-id',
    ]);
}

it('não autoriza nenhuma origem de browser por omissão', function () {
    config(['cors.allowed_origins' => [], 'cors.allowed_origins_patterns' => []]);

    expect(preflight('http://localhost:5000')->headers->get('Access-Control-Allow-Origin'))->toBeNull();
});

it('autoriza uma origem listada', function () {
    config(['cors.allowed_origins' => ['http://localhost:5000']]);

    expect(preflight('http://localhost:5000')->headers->get('Access-Control-Allow-Origin'))->toBe('http://localhost:5000');
});

it('autoriza localhost em qualquer porta quando o padrão está definido, e nada mais', function () {
    config(['cors.allowed_origins' => [], 'cors.allowed_origins_patterns' => ['#^http://localhost:\d+$#']]);

    expect(preflight('http://localhost:53411')->headers->get('Access-Control-Allow-Origin'))->toBe('http://localhost:53411')
        ->and(preflight('https://outro-site.example')->headers->get('Access-Control-Allow-Origin'))->toBeNull();
});
