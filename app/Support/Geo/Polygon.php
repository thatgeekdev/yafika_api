<?php

namespace App\Support\Geo;

use InvalidArgumentException;

/**
 * Polígono simples (anel exterior de um GeoJSON Polygon) com teste
 * "ponto dentro" por lançamento de raio. Um ponto sobre a fronteira ou num
 * vértice conta como dentro: é preferível servir quem está no limite da zona
 * a recusá-lo por um erro de arredondamento do GPS.
 *
 * Coordenadas GeoJSON: [longitude, latitude]. Em zonas urbanas (poucos
 * quilómetros) a geometria plana é exacta o suficiente.
 */
final class Polygon
{
    /** Tolerância (graus, ≈ 1 m) para considerar um ponto sobre a fronteira. */
    private const EPSILON = 1.0e-5;

    /**
     * @param  list<array{0: float, 1: float}>  $ring  [lng, lat] fechado ou aberto
     */
    private function __construct(private readonly array $ring) {}

    /**
     * @param  array<mixed>  $geoJson
     */
    public static function fromGeoJson(array $geoJson): self
    {
        if (($geoJson['type'] ?? null) !== 'Polygon' || ! isset($geoJson['coordinates'][0]) || ! is_array($geoJson['coordinates'][0])) {
            throw new InvalidArgumentException('O polígono tem de ser um GeoJSON do tipo Polygon.');
        }

        $ring = [];
        foreach ($geoJson['coordinates'][0] as $position) {
            if (! is_array($position) || count($position) < 2 || ! is_numeric($position[0]) || ! is_numeric($position[1])) {
                throw new InvalidArgumentException('Posição inválida no polígono.');
            }

            $lng = (float) $position[0];
            $lat = (float) $position[1];

            if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
                throw new InvalidArgumentException('Coordenadas fora do intervalo no polígono.');
            }

            $ring[] = [$lng, $lat];
        }

        // Remove o ponto de fecho repetido, se existir.
        if (count($ring) > 1 && $ring[0] === $ring[count($ring) - 1]) {
            array_pop($ring);
        }

        if (count($ring) < 3) {
            throw new InvalidArgumentException('Um polígono precisa de pelo menos 3 pontos distintos.');
        }

        return new self($ring);
    }

    public function contains(float $latitude, float $longitude): bool
    {
        $count = count($this->ring);
        $inside = false;

        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            [$xi, $yi] = $this->ring[$i];
            [$xj, $yj] = $this->ring[$j];

            if ($this->onSegment($longitude, $latitude, $xi, $yi, $xj, $yj)) {
                return true;
            }

            if ((($yi > $latitude) !== ($yj > $latitude))
                && ($longitude < ($xj - $xi) * ($latitude - $yi) / ($yj - $yi) + $xi)) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    private function onSegment(float $px, float $py, float $ax, float $ay, float $bx, float $by): bool
    {
        $dx = $bx - $ax;
        $dy = $by - $ay;
        $lengthSquared = $dx * $dx + $dy * $dy;

        $t = $lengthSquared === 0.0 ? 0.0 : max(0.0, min(1.0, (($px - $ax) * $dx + ($py - $ay) * $dy) / $lengthSquared));
        $cx = $ax + $t * $dx;
        $cy = $ay + $t * $dy;

        return (($px - $cx) ** 2 + ($py - $cy) ** 2) <= self::EPSILON ** 2;
    }
}
