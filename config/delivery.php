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

];
