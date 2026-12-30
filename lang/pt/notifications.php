<?php

// Textos das notificações, em português de Moçambique. O código de confirmação da entrega nunca entra aqui.
return [
    'order_accepted' => [
        'title' => 'Pedido aceite',
        'body' => 'A loja aceitou o pedido :number e já está a tratar dele.',
    ],
    'order_rejected' => [
        'title' => 'Pedido recusado',
        'body' => 'A loja não pôde aceitar o pedido :number. Pode fazer outro pedido noutra loja.',
    ],
    'order_ready' => [
        'title' => 'Pedido pronto',
        'body' => 'O pedido :number está pronto e à espera do entregador.',
    ],
    'order_picked_up' => [
        'title' => 'A caminho',
        'body' => 'O pedido :number foi recolhido e vai a caminho de si.',
    ],
    'order_delivered' => [
        'title' => 'Pedido entregue',
        'body' => 'O pedido :number foi entregue. Bom proveito!',
    ],
    'order_cancelled' => [
        'title' => 'Pedido cancelado',
        'body' => 'O pedido :number foi cancelado. Se já pagou, o valor será devolvido.',
    ],
    'payment_failed' => [
        'title' => 'Pagamento não concluído',
        'body' => 'O pagamento do pedido :number não foi concluído. Pode tentar de novo.',
    ],
    'offer_received' => [
        'title' => 'Nova entrega',
        'body' => 'Tem uma nova oferta de entrega. Responda nos próximos :seconds segundos.',
    ],
    'store_new_order' => [
        'title' => 'Novo pedido',
        'body' => 'Chegou o pedido :number. Aceite ou recuse.',
    ],
    'store_payment_submitted' => [
        'title' => 'Pagamento para confirmar',
        'body' => 'O cliente do pedido :number enviou a referência do pagamento. Confirme que o recebeu.',
    ],
    'payment_confirmed' => [
        'title' => 'Pagamento confirmado',
        'body' => 'A loja confirmou o pagamento dos produtos do pedido :number. Já tem o comprovativo.',
    ],
    'payment_not_received' => [
        'title' => 'Pagamento não encontrado',
        'body' => 'A loja não encontrou o pagamento do pedido :number. Confirme a referência e envie de novo.',
    ],
];
