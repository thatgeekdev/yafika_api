<?php

use App\Http\Responses\ApiResponse;

it('wraps data without meta when there is none', function () {
    expect(ApiResponse::success(['id' => 1])->getData(true))
        ->toBe(['data' => ['id' => 1]]);
});

it('includes meta when given', function () {
    $response = ApiResponse::success([], ['page' => 2]);

    expect($response->getData(true))->toBe(['data' => [], 'meta' => ['page' => 2]]);
});

it('uses 201 for created resources and 204 for no content', function () {
    expect(ApiResponse::created(['id' => 9])->getStatusCode())->toBe(201)
        ->and(ApiResponse::noContent()->getStatusCode())->toBe(204);
});

it('always renders error details as an object', function () {
    $json = ApiResponse::error('x', 'Mensagem', 400)->getContent();

    expect($json)->toContain('"details":{}');
});
