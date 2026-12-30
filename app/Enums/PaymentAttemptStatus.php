<?php

namespace App\Enums;

/**
 * Estado de uma tentativa de pagamento. O estado do pagamento do pedido
 * (PaymentStatus) resume-se a partir das tentativas.
 */
enum PaymentAttemptStatus: string
{
    /** Criada, ainda sem resposta do fornecedor. */
    case Created = 'created';

    /** À espera: o cliente confirma no telemóvel, ou o numerário será cobrado na entrega. */
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public function isFinal(): bool
    {
        return in_array($this, [self::Paid, self::Failed, self::Expired, self::Cancelled], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
