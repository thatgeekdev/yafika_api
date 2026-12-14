<?php

namespace App\Services\Delivery;

use App\Enums\DeliveryStatus;
use App\Enums\OfferStatus;
use App\Exceptions\ApiException;
use App\Models\CourierPresence;
use App\Models\Delivery;
use App\Models\DeliveryOffer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Resposta do entregador às ofertas e expiração das que ninguém respondeu.
 *
 * A entrega é sempre bloqueada primeiro (FOR UPDATE); com a restrição única
 * "uma entrega activa por entregador" na base de dados, dois entregadores nunca
 * ficam com a mesma entrega nem um entregador com duas.
 */
class OfferService
{
    public function __construct(private readonly DeliveryService $deliveries) {}

    public function accept(User $courier, int $offerId): DeliveryOffer
    {
        return DB::transaction(function () use ($courier, $offerId): DeliveryOffer {
            $offer = $this->ownPendingOffer($courier, $offerId);

            /** @var Delivery $delivery */
            $delivery = Delivery::query()->whereKey($offer->delivery_id)->lockForUpdate()->firstOrFail();

            // Voltar a ler a oferta depois do bloqueio: pode ter expirado ou sido cancelada entretanto.
            $offer->refresh();

            if ($offer->status !== OfferStatus::Pending || $delivery->status !== DeliveryStatus::Offered) {
                throw new ApiException('offer_no_longer_available', 'Esta oferta já não está disponível.', 409);
            }

            if ($offer->isExpiredAt(now())) {
                // O lançamento desfaz a transacção; quem expira a oferta é o comando agendado.
                throw new ApiException('offer_expired', 'A oferta expirou.', 409);
            }

            $presence = CourierPresence::query()->find($courier->id);
            if ($presence === null || ! $presence->is_online) {
                throw new ApiException('courier_offline', 'Fique online para aceitar entregas.', 409);
            }

            if (Delivery::query()->where('courier_id', $courier->id)->whereIn('status', DeliveryStatus::activeValues())->exists()) {
                throw new ApiException('courier_busy', 'Já tem uma entrega em curso.', 409);
            }

            $this->deliveries->apply($delivery, DeliveryStatus::Assigned, ['courier_id' => $courier->id]);

            $offer->forceFill(['status' => OfferStatus::Accepted, 'responded_at' => now()])->save();

            return $offer;
        });
    }

    public function decline(User $courier, int $offerId): DeliveryOffer
    {
        return DB::transaction(function () use ($courier, $offerId): DeliveryOffer {
            $offer = $this->ownPendingOffer($courier, $offerId);

            /** @var Delivery $delivery */
            $delivery = Delivery::query()->whereKey($offer->delivery_id)->lockForUpdate()->firstOrFail();
            $offer->refresh();

            if ($offer->status !== OfferStatus::Pending) {
                throw new ApiException('offer_no_longer_available', 'Esta oferta já não está disponível.', 409);
            }

            $offer->forceFill(['status' => OfferStatus::Declined, 'responded_at' => now()])->save();

            if ($delivery->status === DeliveryStatus::Offered) {
                $this->deliveries->apply($delivery, DeliveryStatus::Unassigned);
            }

            return $offer;
        });
    }

    /**
     * Ofertas pendentes ainda dentro do prazo, para o entregador.
     *
     * @return \Illuminate\Support\Collection<int, DeliveryOffer>
     */
    public function pendingFor(User $courier): \Illuminate\Support\Collection
    {
        return DeliveryOffer::query()
            ->with('delivery.order.store')
            ->where('courier_id', $courier->id)
            ->where('status', OfferStatus::Pending->value)
            ->where('expires_at', '>', now())
            ->oldest('expires_at')
            ->get();
    }

    /**
     * Expira as ofertas vencidas e devolve as entregas à fila.
     */
    public function expireOverdue(): int
    {
        $ids = DeliveryOffer::query()
            ->where('status', OfferStatus::Pending->value)
            ->where('expires_at', '<=', now())
            ->pluck('id');

        $count = 0;

        foreach ($ids as $id) {
            $count += DB::transaction(function () use ($id): int {
                $offer = DeliveryOffer::query()->whereKey($id)->lockForUpdate()->first();

                if ($offer === null || $offer->status !== OfferStatus::Pending) {
                    return 0;
                }

                /** @var Delivery $delivery */
                $delivery = Delivery::query()->whereKey($offer->delivery_id)->lockForUpdate()->firstOrFail();
                $this->expireOne($offer, $delivery);

                return 1;
            });
        }

        return $count;
    }

    private function expireOne(DeliveryOffer $offer, Delivery $delivery): void
    {
        $offer->forceFill(['status' => OfferStatus::Expired, 'responded_at' => now()])->save();

        if ($delivery->status === DeliveryStatus::Offered) {
            $this->deliveries->apply($delivery, DeliveryStatus::Unassigned);
        }
    }

    private function ownPendingOffer(User $courier, int $offerId): DeliveryOffer
    {
        $offer = DeliveryOffer::query()->where('courier_id', $courier->id)->find($offerId);

        if ($offer === null) {
            throw new ApiException('offer_not_found', 'Oferta não encontrada.', 404);
        }

        return $offer;
    }
}
