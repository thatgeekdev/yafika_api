<?php

namespace App\Console\Commands;

use App\Services\Payments\PaymentReconciliationService;
use Illuminate\Console\Command;

class ReconcilePayments extends Command
{
    protected $signature = 'payments:reconcile';

    protected $description = 'Consulta no fornecedor os pagamentos pendentes há alguns minutos.';

    public function handle(PaymentReconciliationService $service): int
    {
        $r = $service->run();

        $this->info("Consultados: {$r['checked']}; actualizados: {$r['updated']}; sem resposta: {$r['errors']}.");

        return self::SUCCESS;
    }
}
