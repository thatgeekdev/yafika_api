<?php

namespace App\Services\Delivery;

use App\Enums\DeliveryStatus;
use App\Exceptions\ApiException;
use App\Models\CourierLocation;
use App\Models\CourierPresence;
use App\Models\Delivery;
use App\Models\User;
use App\Rules\MozambiqueCoordinates;
use Illuminate\Support\Facades\DB;

/**
 * Online/offline e posição dos entregadores. Quem está offline nunca aparece
 * no despacho e não entrega posições.
 */
class CourierPresenceService
{
    public function presence(User $courier): CourierPresence
    {
        return CourierPresence::query()->firstOrCreate(['user_id' => $courier->id], ['is_online' => false]);
    }

    public function goOnline(User $courier): CourierPresence
    {
        $presence = $this->presence($courier);

        if (! $presence->is_online) {
            $presence->forceFill(['is_online' => true, 'online_since' => now()])->save();
        }

        return $presence;
    }

    public function goOffline(User $courier): CourierPresence
    {
        // Com uma entrega em curso não se desaparece: o cliente e a loja estão à espera.
        if ($this->activeDelivery($courier) !== null) {
            throw new ApiException('delivery_in_progress', 'Termine a entrega em curso antes de ficar offline.', 409);
        }

        $presence = $this->presence($courier);
        $presence->forceFill(['is_online' => false, 'online_since' => null])->save();

        return $presence;
    }

    public function updateLocation(User $courier, float $latitude, float $longitude): CourierPresence
    {
        $presence = $this->presence($courier);

        if (! $presence->is_online) {
            throw new ApiException('courier_offline', 'Fique online para enviar a sua posição.', 409);
        }

        if (! MozambiqueCoordinates::contains($latitude, $longitude)) {
            throw new ApiException('invalid_location', 'A posição tem de estar em Moçambique.', 422);
        }

        $now = now();
        $delivery = $this->activeDelivery($courier);

        DB::transaction(function () use ($presence, $courier, $latitude, $longitude, $now, $delivery): void {
            $presence->forceFill(['latitude' => $latitude, 'longitude' => $longitude, 'located_at' => $now])->save();

            CourierLocation::query()->create([
                'user_id' => $courier->id,
                'delivery_id' => $delivery?->id,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'recorded_at' => $now,
            ]);
        });

        return $presence;
    }

    public function activeDelivery(User $courier): ?Delivery
    {
        return Delivery::query()
            ->where('courier_id', $courier->id)
            ->whereIn('status', DeliveryStatus::activeValues())
            ->first();
    }

    /**
     * Apaga posições mais antigas do que a retenção configurada.
     */
    public function pruneLocations(): int
    {
        $days = (int) config('delivery.location_retention_days');

        return CourierLocation::query()->where('recorded_at', '<', now()->subDays($days))->delete();
    }
}
