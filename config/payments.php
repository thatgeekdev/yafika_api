<?php

return [

    /*
    | Que fornecedor trata cada método electrónico. Vazio = método indisponível.
    | O fornecedor M-Pesa real ainda não foi escolhido (decisão do dono do projecto):
    | até lá, `fake` serve para testes e staging e nunca para produção.
    */
    'mpesa' => [
        'driver' => env('PAYMENTS_MPESA_DRIVER') ?: null,
    ],

    /*
    | Gateway falso (testes e staging). Resultado de um pagamento novo quando nada
    | o decidiu: pending, paid ou failed. O segredo assina os webhooks de teste.
    */
    'fake' => [
        'default_outcome' => env('PAYMENTS_FAKE_OUTCOME', 'pending'),
        'webhook_secret' => env('PAYMENTS_FAKE_WEBHOOK_SECRET', 'fake-webhook-secret-only-for-tests'),
    ],

    /*
    | Depois de quantos minutos um pagamento pendente é consultado no fornecedor (reconciliação).
    */
    'reconcile_after_minutes' => (int) env('PAYMENTS_RECONCILE_AFTER_MINUTES', 3),

];
