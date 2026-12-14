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
