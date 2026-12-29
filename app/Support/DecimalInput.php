<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Converte o que a equipa escreve no painel ("100", "100,50", "1.30") em
 * inteiros, sem passar por float: centavos, pontos-base. Aceita vírgula ou
 * ponto decimal e recusa tudo o que não seja um número positivo.
 */
final class DecimalInput
{
    /**
     * "12,5" com escala 2 → 1250. Mais casas decimais do que a escala é erro (nunca se arredonda em silêncio).
     */
    public static function toScaled(string|int|float|null $input, int $scale): int
    {
        $text = trim((string) $input);
        $text = str_replace(["\u{00A0}", ' '], '', $text);

        if (! preg_match('/^(\d{1,12})(?:[.,](\d+))?$/', $text, $match)) {
            throw new InvalidArgumentException('Escreva um número válido, por exemplo 100 ou 100,50.');
        }

        $decimals = $match[2] ?? '';

        if (strlen($decimals) > $scale) {
            throw new InvalidArgumentException("Use no máximo {$scale} casas decimais.");
        }

        $decimals = str_pad($decimals, $scale, '0');

        return (int) ($match[1].$decimals);
    }

    /**
     * 1250 com escala 2 → "12,50" (vírgula decimal, sem milhares: serve de valor de campo).
     */
    public static function fromScaled(?int $value, int $scale): string
    {
        if ($value === null) {
            return '';
        }

        if ($scale === 0) {
            return (string) $value;
        }

        $divisor = 10 ** $scale;

        return intdiv($value, $divisor).','.str_pad((string) ($value % $divisor), $scale, '0', STR_PAD_LEFT);
    }
}
