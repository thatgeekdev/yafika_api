<?php

use App\Support\Geo\Distance;
use App\Support\Geo\Polygon;

function square(): Polygon
{
    return Polygon::fromGeoJson(['type' => 'Polygon', 'coordinates' => [[
        [34.80, -19.88], [34.90, -19.88], [34.90, -19.78], [34.80, -19.78], [34.80, -19.88],
    ]]]);
}

it('contains points inside', function () {
    expect(square()->contains(-19.83, 34.85))->toBeTrue()
        ->and(square()->contains(-19.8799, 34.8001))->toBeTrue();
});

it('rejects points outside', function (float $lat, float $lng) {
    expect(square()->contains($lat, $lng))->toBeFalse();
})->with([
    'norte' => [-19.70, 34.85],
    'sul' => [-19.95, 34.85],
    'este' => [-19.83, 35.00],
    'oeste' => [-19.83, 34.70],
    'coordenadas trocadas' => [34.85, -19.83],
]);

it('treats the border and the vertices as inside', function (float $lat, float $lng) {
    expect(square()->contains($lat, $lng))->toBeTrue();
})->with([
    'lado norte' => [-19.78, 34.85],
    'lado oeste' => [-19.83, 34.80],
    'vértice' => [-19.88, 34.90],
    'a menos de 1 m da fronteira' => [-19.83, 34.800001],
]);

it('rejects a point just beyond the border', function () {
    expect(square()->contains(-19.83, 34.7999))->toBeFalse();
});

it('handles concave polygons', function () {
    // Forma em "L": o canto superior direito está fora.
    $l = Polygon::fromGeoJson(['type' => 'Polygon', 'coordinates' => [[
        [0, 0], [2, 0], [2, 1], [1, 1], [1, 2], [0, 2], [0, 0],
    ]]]);

    expect($l->contains(0.5, 0.5))->toBeTrue()
        ->and($l->contains(1.5, 0.5))->toBeTrue()
        ->and($l->contains(1.5, 1.5))->toBeFalse();
});

it('accepts a ring without the closing point', function () {
    $open = Polygon::fromGeoJson(['type' => 'Polygon', 'coordinates' => [[[0, 0], [1, 0], [1, 1], [0, 1]]]]);

    expect($open->contains(0.5, 0.5))->toBeTrue();
});

it('refuses invalid GeoJSON', function (array $geoJson) {
    expect(fn () => Polygon::fromGeoJson($geoJson))->toThrow(InvalidArgumentException::class);
})->with([
    'tipo errado' => [['type' => 'Point', 'coordinates' => [34.8, -19.8]]],
    'sem coordenadas' => [['type' => 'Polygon']],
    'só dois pontos' => [['type' => 'Polygon', 'coordinates' => [[[0, 0], [1, 1]]]]],
    'posição inválida' => [['type' => 'Polygon', 'coordinates' => [[[0, 0], ['a', 1], [1, 1]]]]],
    'latitude impossível' => [['type' => 'Polygon', 'coordinates' => [[[0, 0], [1, 95], [1, 1]]]]],
]);

it('computes the great-circle distance', function () {
    expect(Distance::metres(-19.83, 34.85, -19.83, 34.85))->toBe(0.0);

    // 0,01° de latitude ≈ 1 112 m.
    expect(Distance::metres(-19.83, 34.85, -19.84, 34.85))->toBeBetween(1110.0, 1114.0);

    // Simétrica.
    expect(Distance::metres(-19.83, 34.85, -19.90, 34.95))
        ->toEqualWithDelta(Distance::metres(-19.90, 34.95, -19.83, 34.85), 0.001);
});
