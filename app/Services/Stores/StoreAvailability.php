<?php

namespace App\Services\Stores;

use App\Models\Store;
use App\Models\StoreHour;
use App\Models\StoreHourException;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Diz se uma loja está aberta num instante, no fuso da sua cidade.
 *
 * Regras:
 * - um dia excepcional (feriado ou horário especial) substitui o horário
 *   semanal desse dia;
 * - uma janela que fecha depois da meia-noite (18:00 → 02:00) continua no
 *   dia seguinte, a não ser que o dia em que começou tenha sido fechado;
 * - abre à hora exacta de abertura e fecha à hora exacta de fecho
 *   (abertura inclusiva, fecho exclusivo).
 *
 * Só olha para o horário. Publicação e pausa são tratadas em
 * isAcceptingOrders().
 */
class StoreAvailability
{
    public function isOpenAt(Store $store, ?CarbonInterface $at = null): bool
    {
        $local = CarbonImmutable::instance($at ?? now())->setTimezone($this->timezone($store));

        $store->loadMissing(['hours', 'hourExceptions']);

        $time = $local->format('H:i:s');
        $date = $local->startOfDay();

        foreach ($this->windowsFor($store, $date) as [$opens, $closes]) {
            $crossesMidnight = $closes <= $opens;

            if ($crossesMidnight ? $time >= $opens : ($time >= $opens && $time < $closes)) {
                return true;
            }
        }

        // Janelas de ontem que acabam hoje de madrugada.
        foreach ($this->windowsFor($store, $date->subDay()) as [$opens, $closes]) {
            if ($closes <= $opens && $time < $closes) {
                return true;
            }
        }

        return false;
    }

    /**
     * Aberta no horário e a aceitar pedidos: publicada e não pausada.
     */
    public function isAcceptingOrders(Store $store, ?CarbonInterface $at = null): bool
    {
        return $store->is_published && ! $store->is_paused && $this->isOpenAt($store, $at);
    }

    /**
     * @return list<array{0: string, 1: string}> Pares [abre, fecha] em HH:MM:SS.
     */
    private function windowsFor(Store $store, CarbonImmutable $date): array
    {
        /** @var StoreHourException|null $exception */
        $exception = $store->hourExceptions->first(
            fn (StoreHourException $e) => $e->date->toDateString() === $date->toDateString(),
        );

        if ($exception !== null) {
            return $exception->is_closed || $exception->opens_at === null || $exception->closes_at === null
                ? []
                : [[$this->normalise($exception->opens_at), $this->normalise($exception->closes_at)]];
        }

        return $store->hours
            ->filter(fn (StoreHour $hour) => $hour->day_of_week === $date->dayOfWeekIso)
            ->map(fn (StoreHour $hour) => [$this->normalise($hour->opens_at), $this->normalise($hour->closes_at)])
            ->values()
            ->all();
    }

    private function normalise(string $time): string
    {
        return strlen($time) === 5 ? $time.':00' : $time;
    }

    private function timezone(Store $store): string
    {
        $store->loadMissing('city');

        return $store->city->timezone ?: (string) config('app.display_timezone', 'Africa/Maputo');
    }
}
