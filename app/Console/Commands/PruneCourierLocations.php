<?php

namespace App\Console\Commands;

use App\Services\Delivery\CourierPresenceService;
use Illuminate\Console\Command;

class PruneCourierLocations extends Command
{
    protected $signature = 'couriers:prune-locations';

    protected $description = 'Apaga o histórico de posições dos entregadores mais antigo do que a retenção configurada.';

    public function handle(CourierPresenceService $service): int
    {
        $this->info('Posições apagadas: '.$service->pruneLocations().'.');

        return self::SUCCESS;
    }
}
