<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduled tasks (run with `php artisan schedule:work` locally)
|--------------------------------------------------------------------------
*/

// Expired API tokens are useless; keep the table small.
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Pedidos parados (loja sem responder, pagamento por concluir): a cada minuto.
Schedule::command('orders:expire')->everyMinute()->withoutOverlapping()->onOneServer();

// Pagamentos pendentes sem callback: consulta o fornecedor a cada minuto.
Schedule::command('payments:reconcile')->everyMinute()->withoutOverlapping()->onOneServer();

// Posições dos entregadores: guardam-se só 30 dias (COURIER_LOCATION_RETENTION_DAYS).
Schedule::command('couriers:prune-locations')->dailyAt('03:30')->onOneServer();

// Ofertas de entrega sem resposta voltam à fila (prazo em DELIVERY_OFFER_TTL_SECONDS).
Schedule::command('deliveries:expire-offers')->everyMinute()->withoutOverlapping()->onOneServer();

// Pedidos concluídos sem comissão no momento voltam a ser lançados quando ela existir.
Schedule::command('ledger:post-pending')->hourly()->withoutOverlapping()->onOneServer();
