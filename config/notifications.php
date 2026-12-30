<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Push driver
    |--------------------------------------------------------------------------
    |
    | "log":   regista só que houve um push (nunca o texto), para desenvolvimento.
    | "array": guarda em memória (testes).
    |
    | O fornecedor real (FCM) entra como mais um driver quando as credenciais
    | do projecto Firebase existirem. Nenhuma credencial vive no repositório.
    |
    */

    'push_driver' => env('PUSH_DRIVER', 'log'),

];
