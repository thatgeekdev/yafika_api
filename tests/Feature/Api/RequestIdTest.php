<?php

use Illuminate\Support\Str;

it('generates a request id when the client sends none', function () {
    $id = $this->getJson('/api/v1/health')->headers->get('X-Request-Id');

    expect(Str::isUuid($id))->toBeTrue();
});

it('keeps a safe request id sent by the client', function () {
    $this->getJson('/api/v1/health', ['X-Request-Id' => 'app-1234abcd'])
        ->assertHeader('X-Request-Id', 'app-1234abcd');
});

it('replaces an unsafe request id sent by the client', function (string $unsafe) {
    $id = $this->getJson('/api/v1/health', ['X-Request-Id' => $unsafe])->headers->get('X-Request-Id');

    expect($id)->not->toBe($unsafe)
        ->and(Str::isUuid($id))->toBeTrue();
})->with([
    'too short' => 'abc',
    'too long' => str_repeat('a', 65),
    'header injection' => "abcd1234\r\nSet-Cookie: x=1",
    'odd characters' => '<script>alert(1)</script>',
]);

it('adds the request id to web responses too', function () {
    expect($this->get('/')->headers->has('X-Request-Id'))->toBeTrue();
});
