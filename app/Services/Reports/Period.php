<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;

/**
 * Um intervalo de dias de Maputo (inclusivo nas duas pontas) para os dashboards.
 * Sabe dar o intervalo anterior, com o mesmo número de dias, para comparar.
 */
final readonly class Period
{
    public const TZ = 'Africa/Maputo';

    public const MAX_DAYS = 366;

    public const PRESETS = [
        'today' => 'Hoje',
        '7d' => 'Últimos 7 dias',
        '30d' => 'Últimos 30 dias',
        'month' => 'Este mês',
        'last_month' => 'Mês passado',
        'custom' => 'Datas livres',
    ];

    private function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
    ) {}

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TZ)->startOfDay();
    }

    /** Dois dias "Y-m-d". Se vierem trocados, troca-se; nunca passa de um ano. */
    public static function between(string $from, string $to): self
    {
        $a = CarbonImmutable::parse($from, self::TZ)->startOfDay();
        $b = CarbonImmutable::parse($to, self::TZ)->startOfDay();

        if ($a->gt($b)) {
            [$a, $b] = [$b, $a];
        }

        if ($a->diffInDays($b) >= self::MAX_DAYS) {
            $a = $b->subDays(self::MAX_DAYS - 1);
        }

        return new self($a, $b);
    }

    public static function preset(string $preset, ?string $from = null, ?string $until = null): self
    {
        $today = self::today();

        return match ($preset) {
            'today' => new self($today, $today),
            '30d' => new self($today->subDays(29), $today),
            'month' => new self($today->startOfMonth(), $today),
            'last_month' => new self($today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()->startOfDay()),
            'custom' => filled($from) || filled($until)
                ? self::between((string) ($from ?: $until), (string) ($until ?: $from))
                : new self($today->subDays(6), $today),
            default => new self($today->subDays(6), $today),
        };
    }

    /**
     * @param  array<string, mixed>|null  $filters  os filtros do dashboard (preset, from, until)
     */
    public static function fromFilters(?array $filters): self
    {
        $preset = (string) ($filters['preset'] ?? '7d');

        return self::preset(
            array_key_exists($preset, self::PRESETS) ? $preset : '7d',
            isset($filters['from']) ? (string) $filters['from'] : null,
            isset($filters['until']) ? (string) $filters['until'] : null,
        );
    }

    /** Início, em UTC (inclusivo). */
    public function start(): CarbonImmutable
    {
        return $this->from->utc();
    }

    /** Fim, em UTC (exclusivo): o princípio do dia seguinte ao último. */
    public function end(): CarbonImmutable
    {
        return $this->to->addDay()->startOfDay()->utc();
    }

    public function dayCount(): int
    {
        return (int) $this->from->diffInDays($this->to) + 1;
    }

    /** O intervalo imediatamente antes, com o mesmo número de dias. */
    public function previous(): self
    {
        $days = $this->dayCount();
        $to = $this->from->subDay();

        return new self($to->subDays($days - 1), $to);
    }

    /**
     * @return list<string> cada dia como "Y-m-d"
     */
    public function days(): array
    {
        $days = [];

        for ($i = 0; $i < $this->dayCount(); $i++) {
            $days[] = $this->from->addDays($i)->format('Y-m-d');
        }

        return $days;
    }

    public function label(): string
    {
        return $this->from->equalTo($this->to)
            ? $this->from->format('d/m/Y')
            : $this->from->format('d/m/Y').' a '.$this->to->format('d/m/Y');
    }
}
