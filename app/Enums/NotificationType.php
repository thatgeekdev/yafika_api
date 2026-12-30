<?php

namespace App\Enums;

/**
 * Eventos que geram uma notificação. O texto vem de lang/pt/notifications.php com a mesma chave.
 */
enum NotificationType: string
{
    case OrderAccepted = 'order_accepted';
    case OrderRejected = 'order_rejected';
    case OrderReady = 'order_ready';
    case OrderPickedUp = 'order_picked_up';
    case OrderDelivered = 'order_delivered';
    case OrderCancelled = 'order_cancelled';
    case PaymentFailed = 'payment_failed';
    case OfferReceived = 'offer_received';
    case StoreNewOrder = 'store_new_order';
    case StorePaymentSubmitted = 'store_payment_submitted';
    case PaymentConfirmed = 'payment_confirmed';
    case PaymentNotReceived = 'payment_not_received';
}
