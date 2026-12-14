<?php

return [

    /*
    | Validade de uma cotação, em minutos. Depois disto o pedido tem de pedir
    | uma cotação nova (o preço e a disponibilidade podem ter mudado).
    */
    'quote_ttl_minutes' => (int) env('DELIVERY_QUOTE_TTL_MINUTES', 10),

    /*
    | Limites de tamanho de um pedido de cotação (protecção contra abusos).
    */
    'max_quote_lines' => 30,
    'max_quantity_per_line' => 50,

    /*
    | Prazos automáticos dos pedidos, em minutos. Valores comerciais ainda por decidir:
    | sem valor (vazio) a tarefa não cancela nada. Mais tarde passam a configurações
    | editáveis no painel (commit 7.3).
    */
    'store_accept_timeout_minutes' => env('ORDER_STORE_ACCEPT_TIMEOUT_MINUTES') !== null && env('ORDER_STORE_ACCEPT_TIMEOUT_MINUTES') !== ''
        ? (int) env('ORDER_STORE_ACCEPT_TIMEOUT_MINUTES')
        : null,

    'payment_timeout_minutes' => env('ORDER_PAYMENT_TIMEOUT_MINUTES') !== null && env('ORDER_PAYMENT_TIMEOUT_MINUTES') !== ''
        ? (int) env('ORDER_PAYMENT_TIMEOUT_MINUTES')
        : null,

];
