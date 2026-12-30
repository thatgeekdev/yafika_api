<?php

namespace App\Enums;

/**
 * As duas partes de um pedido em pagamento directo.
 */
enum PaymentPartKind: string
{
    /** Os produtos, pagos à loja. */
    case Products = 'products';
    /** A entrega, paga em numerário ao entregador. */
    case Delivery = 'delivery';
}
