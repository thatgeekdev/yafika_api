<?php

return [

    /*
    | Um pedido parado no mesmo estado há mais minutos do que isto aparece em
    | destaque no monitor. Sem valor, nada é marcado como atrasado. É editável no
    | painel (configuração order.late_after_minutes).
    */
    'late_after_minutes' => env('ORDER_LATE_AFTER_MINUTES') !== null && env('ORDER_LATE_AFTER_MINUTES') !== ''
        ? (int) env('ORDER_LATE_AFTER_MINUTES')
        : null,

];
