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

    /*
    |--------------------------------------------------------------------------
    | Entregadores
    |--------------------------------------------------------------------------
    | Quanto tempo uma oferta fica à espera de resposta, e quanto tempo se
    | guardam as posições. O prazo da oferta vai para as configurações da
    | plataforma na Fase 7.
    */
    'offer_ttl_seconds' => (int) env('DELIVERY_OFFER_TTL_SECONDS', 60),

    'location_retention_days' => (int) env('COURIER_LOCATION_RETENTION_DAYS', 30),

    // Posição mais antiga do que isto deixa de contar para o despacho.
    'location_fresh_minutes' => (int) env('COURIER_LOCATION_FRESH_MINUTES', 10),

    // Código que o cliente diz ao entregador.
    'code_max_attempts' => 5,

    'code_ttl_hours' => (int) env('DELIVERY_CODE_TTL_HOURS', 12),

    /*
    | Limite de numerário que um entregador pode ter consigo sem o entregar. É um valor
    | comercial por decidir: sem valor (null) não há limite e nenhuma oferta é travada.
    */
    'cash_limit_minor' => env('COURIER_CASH_LIMIT_MINOR') !== null ? (int) env('COURIER_CASH_LIMIT_MINOR') : null,

];
