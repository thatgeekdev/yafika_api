<?php

namespace App\Console\Commands;

use App\Services\Delivery\DeliveryCompletionService;
use Illuminate\Console\Command;

class PostPendingLedger extends Command
{
    protected $signature = 'ledger:post-pending';

    protected $description = 'Lança no razão as entregas concluídas que ainda não foram lançadas.';

    public function handle(DeliveryCompletionService $completion): int
    {
        $this->info('Pedidos lançados: '.$completion->postPendingLedger().'.');

        return self::SUCCESS;
    }
}
