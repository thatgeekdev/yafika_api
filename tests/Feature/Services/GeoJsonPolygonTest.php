<?php

use App\Support\Geo\GeoJsonPolygon;

function zoneSquare(): array
{
    return ['type' => 'Polygon', 'coordinates' => [[[34.8, -19.9], [34.9, -19.9], [34.9, -19.8], [34.8, -19.8], [34.8, -19.9]]]];
}

it('accepts a plain polygon and returns it closed', function () {
    $result = GeoJsonPolygon::normalise(zoneSquare());

    expect($result['type'])->toBe('Polygon')
        ->and($result['coordinates'][0])->toHaveCount(5)
        ->and($result['coordinates'][0][0])->toBe($result['coordinates'][0][4]);
});

it('accepts an open ring, a Feature and a FeatureCollection with one zone', function () {
    $open = ['type' => 'Polygon', 'coordinates' => [[[34.8, -19.9], [34.9, -19.9], [34.9, -19.8], [34.8, -19.8]]]];
    $feature = ['type' => 'Feature', 'properties' => [], 'geometry' => zoneSquare()];
    $collection = ['type' => 'FeatureCollection', 'features' => [$feature]];

    expect(GeoJsonPolygon::normalise($open)['coordinates'][0])->toHaveCount(5)
        ->and(GeoJsonPolygon::normalise($feature)['coordinates'][0])->toHaveCount(5)
        ->and(GeoJsonPolygon::normalise(json_encode($collection))['coordinates'][0])->toHaveCount(5);
});

it('drops the altitude that some tools add to each position', function () {
    $withAltitude = ['type' => 'Polygon', 'coordinates' => [[[34.8, -19.9, 0], [34.9, -19.9, 0], [34.9, -19.8, 0], [34.8, -19.8, 0]]]];

    expect(GeoJsonPolygon::normalise($withAltitude)['coordinates'][0][0])->toBe([34.8, -19.9]);
});

it('refuses text that is not JSON', function () {
    GeoJsonPolygon::normalise('isto não é json');
})->throws(InvalidArgumentException::class, 'GeoJSON válido');

it('refuses other geometry types', function () {
    GeoJsonPolygon::normalise(['type' => 'Point', 'coordinates' => [34.8, -19.9]]);
})->throws(InvalidArgumentException::class, 'Polygon');

it('refuses a collection with more than one zone', function () {
    GeoJsonPolygon::normalise(['type' => 'FeatureCollection', 'features' => [
        ['type' => 'Feature', 'geometry' => zoneSquare()],
        ['type' => 'Feature', 'geometry' => zoneSquare()],
    ]]);
})->throws(InvalidArgumentException::class, 'uma só zona');

it('refuses holes', function () {
    $polygon = zoneSquare();
    $polygon['coordinates'][] = [[34.84, -19.86], [34.86, -19.86], [34.86, -19.84], [34.84, -19.84], [34.84, -19.86]];

    GeoJsonPolygon::normalise($polygon);
})->throws(InvalidArgumentException::class, 'buracos');

it('refuses fewer than three distinct points', function () {
    GeoJsonPolygon::normalise(['type' => 'Polygon', 'coordinates' => [[[34.8, -19.9], [34.9, -19.9], [34.8, -19.9]]]]);
})->throws(InvalidArgumentException::class, 'pelo menos 3');

it('refuses swapped latitude and longitude', function () {
    GeoJsonPolygon::normalise(['type' => 'Polygon', 'coordinates' => [[[-19.9, 34.8], [-19.9, 34.9], [-19.8, 34.9], [-19.8, 34.8]]]]);
})->throws(InvalidArgumentException::class, 'fora de Moçambique');

it('refuses points outside Mozambique', function () {
    GeoJsonPolygon::normalise(['type' => 'Polygon', 'coordinates' => [[[0, 0], [1, 0], [1, 1], [0, 1]]]]);
})->throws(InvalidArgumentException::class, 'fora de Moçambique');

it('refuses points that are all in a line', function () {
    GeoJsonPolygon::normalise(['type' => 'Polygon', 'coordinates' => [[[34.8, -19.9], [34.85, -19.85], [34.9, -19.8]]]]);
})->throws(InvalidArgumentException::class, 'não tem superfície');

it('refuses a bow-tie that crosses itself', function () {
    GeoJsonPolygon::normalise(['type' => 'Polygon', 'coordinates' => [[[34.8, -19.9], [34.9, -19.8], [34.9, -19.9], [34.8, -19.8]]]]);
})->throws(InvalidArgumentException::class, 'cruza');

it('refuses too many points', function () {
    $ring = [];
    for ($i = 0; $i < 600; $i++) {
        $angle = 2 * M_PI * $i / 600;
        $ring[] = [34.85 + 0.05 * cos($angle), -19.85 + 0.05 * sin($angle)];
    }

    GeoJsonPolygon::normalise(['type' => 'Polygon', 'coordinates' => [$ring]]);
})->throws(InvalidArgumentException::class, 'pontos a mais');

it('accepts a concave polygon that does not cross itself', function () {
    $l = ['type' => 'Polygon', 'coordinates' => [[[34.8, -19.9], [34.9, -19.9], [34.9, -19.85], [34.85, -19.85], [34.85, -19.8], [34.8, -19.8]]]];

    expect(GeoJsonPolygon::normalise($l)['coordinates'][0])->toHaveCount(7);
});
