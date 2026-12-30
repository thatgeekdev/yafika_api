<?php

namespace App\Enums;

enum PaymentPartStatus: string
{
    case Pending = 'pending';
    /** O cliente enviou a referência; a loja ainda vai confirmar. */
    case Submitted = 'submitted';
    case Confirmed = 'confirmed';
    /** A loja não encontrou o pagamento; o cliente pode enviar outra referência. */
    case Rejected = 'rejected';
}
