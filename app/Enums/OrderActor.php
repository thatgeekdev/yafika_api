<?php

namespace App\Enums;

/**
 * Quem faz uma mudança de estado. Vai para o histórico do pedido.
 */
enum OrderActor: string
{
    case Customer = 'customer';
    case Partner = 'partner';
    case Operator = 'operator';
    case System = 'system';
}
