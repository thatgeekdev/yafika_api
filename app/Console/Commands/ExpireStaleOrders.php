<?php

namespace App\Console\Commands;

use App\Services\Orders\OrderExpirationService;
use Illuminate\Console\Command;

class ExpireStaleOrders extends Command
{
    protected $signature = 'orders:expire';

    protected $description = 'Cancela pedidos que a loja não aceitou a tempo e pedidos à espera de pagamento expirado.';

    public function handle(OrderExpirationService $service): int
    {
        $result = $service->run();

        $this->info("Cancelados: {$result['store']} sem resposta da loja, {$result['payment']} com pagamento expirado.");

        return self::SUCCESS;
    }
}
