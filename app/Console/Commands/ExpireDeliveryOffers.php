<?php

namespace App\Console\Commands;

use App\Services\Delivery\OfferService;
use Illuminate\Console\Command;

class ExpireDeliveryOffers extends Command
{
    protected $signature = 'deliveries:expire-offers';

    protected $description = 'Expira as ofertas de entrega sem resposta e devolve as entregas à fila.';

    public function handle(OfferService $offers): int
    {
        $this->info('Ofertas expiradas: '.$offers->expireOverdue().'.');

        return self::SUCCESS;
    }
}
