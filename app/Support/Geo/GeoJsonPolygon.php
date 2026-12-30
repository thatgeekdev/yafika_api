<?php

namespace App\Support\Geo;

use App\Rules\MozambiqueCoordinates;
use InvalidArgumentException;

/**
 * Lê e valida o polígono que a equipa cola no painel. Aceita o que as
 * ferramentas de desenho (geojson.io, por exemplo) exportam: um Polygon, um
 * Feature com um Polygon ou uma FeatureCollection com uma só zona. Devolve
 * sempre um Polygon GeoJSON simples, com o anel fechado, pronto a guardar.
 *
 * Recusa, com uma mensagem em português, tudo o que daria uma zona errada
 * sem aviso: pontos fora de Moçambique (latitude e longitude trocadas),
 * áreas sem superfície e linhas que se cruzam.
 */
final class GeoJsonPolygon
{
    public const MAX_POINTS = 500;

    /**
     * @param  string|array<mixed>  $input
     * @return array{type: string, coordinates: list<list<array{0: float, 1: float}>>}
     *
     * @throws InvalidArgumentException
     */
    public static function normalise(string|array $input): array
    {
        $data = is_string($input) ? self::decode($input) : $input;
        $geometry = self::geometry($data);

        $rings = $geometry['coordinates'] ?? null;
        if (! is_array($rings) || $rings === [] || ! is_array($rings[0])) {
            throw new InvalidArgumentException('O polígono não tem coordenadas.');
        }

        if (count($rings) > 1) {
            throw new InvalidArgumentException('A zona não pode ter buracos: use só o contorno exterior.');
        }

        $points = [];
        foreach ($rings[0] as $position) {
            if (! is_array($position) || count($position) < 2 || ! is_numeric($position[0]) || ! is_numeric($position[1])) {
                throw new InvalidArgumentException('Há uma posição inválida nas coordenadas.');
            }

            $points[] = [round((float) $position[0], 6), round((float) $position[1], 6)];
        }

        // Fecha ou abre o anel de forma uniforme: trabalha-se sem o ponto repetido.
        if (count($points) > 1 && $points[0] === $points[count($points) - 1]) {
            array_pop($points);
        }

        $points = self::withoutRepeats($points);

        if (count($points) < 3) {
            throw new InvalidArgumentException('Uma zona precisa de pelo menos 3 pontos diferentes.');
        }

        if (count($points) > self::MAX_POINTS) {
            throw new InvalidArgumentException('A zona tem pontos a mais (máximo '.self::MAX_POINTS.'). Simplifique o contorno.');
        }

        foreach ($points as [$lng, $lat]) {
            if (! MozambiqueCoordinates::contains($lat, $lng)) {
                throw new InvalidArgumentException(
                    'Há um ponto fora de Moçambique. Confirme que cada posição é [longitude, latitude], por esta ordem '
                    .'(a longitude da Beira é cerca de 34,8 e a latitude cerca de -19,8).'
                );
            }
        }

        if (self::selfIntersects($points)) {
            throw new InvalidArgumentException('O contorno cruza-se a si próprio. Corrija a ordem dos pontos.');
        }

        if (abs(self::area($points)) < 1.0e-9) {
            throw new InvalidArgumentException('A zona não tem superfície: os pontos estão todos em linha.');
        }

        $points[] = $points[0];

        return ['type' => 'Polygon', 'coordinates' => [$points]];
    }

    /**
     * @return array<mixed>
     */
    private static function decode(string $text): array
    {
        $decoded = json_decode(trim($text), true);

        if (! is_array($decoded)) {
            throw new InvalidArgumentException('O texto não é um GeoJSON válido. Cole o conteúdo exportado, começando por "{".');
        }

        return $decoded;
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private static function geometry(array $data): array
    {
        $type = $data['type'] ?? null;

        if ($type === 'FeatureCollection') {
            $features = $data['features'] ?? [];

            if (! is_array($features) || count($features) !== 1 || ! is_array($features[0])) {
                throw new InvalidArgumentException('Cole uma só zona de cada vez (a colecção tem de ter exactamente 1 elemento).');
            }

            return self::geometry($features[0]);
        }

        if ($type === 'Feature') {
            $geometry = $data['geometry'] ?? null;

            if (! is_array($geometry)) {
                throw new InvalidArgumentException('O elemento não tem geometria.');
            }

            return self::geometry($geometry);
        }

        if ($type !== 'Polygon') {
            throw new InvalidArgumentException('A zona tem de ser do tipo Polygon (um só contorno).');
        }

        return $data;
    }

    /**
     * @param  list<array{0: float, 1: float}>  $points
     * @return list<array{0: float, 1: float}>
     */
    private static function withoutRepeats(array $points): array
    {
        $clean = [];

        foreach ($points as $point) {
            if ($clean === [] || $clean[count($clean) - 1] !== $point) {
                $clean[] = $point;
            }
        }

        if (count($clean) > 1 && $clean[0] === $clean[count($clean) - 1]) {
            array_pop($clean);
        }

        return $clean;
    }

    /**
     * @param  list<array{0: float, 1: float}>  $points
     */
    private static function area(array $points): float
    {
        $sum = 0.0;
        $count = count($points);

        for ($i = 0; $i < $count; $i++) {
            [$x1, $y1] = $points[$i];
            [$x2, $y2] = $points[($i + 1) % $count];
            $sum += $x1 * $y2 - $x2 * $y1;
        }

        return $sum / 2;
    }

    /**
     * @param  list<array{0: float, 1: float}>  $points
     */
    private static function selfIntersects(array $points): bool
    {
        $count = count($points);

        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $adjacent = $j === $i + 1 || ($i === 0 && $j === $count - 1);

                if ($adjacent) {
                    continue;
                }

                if (self::segmentsIntersect(
                    $points[$i], $points[($i + 1) % $count],
                    $points[$j], $points[($j + 1) % $count],
                )) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array{0: float, 1: float}  $a
     * @param  array{0: float, 1: float}  $b
     * @param  array{0: float, 1: float}  $c
     * @param  array{0: float, 1: float}  $d
     */
    private static function segmentsIntersect(array $a, array $b, array $c, array $d): bool
    {
        $o1 = self::orientation($a, $b, $c);
        $o2 = self::orientation($a, $b, $d);
        $o3 = self::orientation($c, $d, $a);
        $o4 = self::orientation($c, $d, $b);

        if ($o1 !== $o2 && $o3 !== $o4) {
            return true;
        }

        return ($o1 === 0 && self::within($a, $c, $b))
            || ($o2 === 0 && self::within($a, $d, $b))
            || ($o3 === 0 && self::within($c, $a, $d))
            || ($o4 === 0 && self::within($c, $b, $d));
    }

    /**
     * @param  array{0: float, 1: float}  $p
     * @param  array{0: float, 1: float}  $q
     * @param  array{0: float, 1: float}  $r
     */
    private static function orientation(array $p, array $q, array $r): int
    {
        $value = ($q[1] - $p[1]) * ($r[0] - $q[0]) - ($q[0] - $p[0]) * ($r[1] - $q[1]);

        if (abs($value) < 1.0e-12) {
            return 0;
        }

        return $value > 0 ? 1 : 2;
    }

    /**
     * O ponto q está dentro da caixa do segmento p–r (já se sabe que são colineares).
     *
     * @param  array{0: float, 1: float}  $p
     * @param  array{0: float, 1: float}  $q
     * @param  array{0: float, 1: float}  $r
     */
    private static function within(array $p, array $q, array $r): bool
    {
        return $q[0] <= max($p[0], $r[0]) && $q[0] >= min($p[0], $r[0])
            && $q[1] <= max($p[1], $r[1]) && $q[1] >= min($p[1], $r[1]);
    }
}
