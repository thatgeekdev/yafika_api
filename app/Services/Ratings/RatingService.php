<?php

namespace App\Services\Ratings;

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Exceptions\ApiException;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\Rating;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Avaliação do pedido: loja (1 a 5) e, se houve entregador, entregador (1 a 5).
 * Só o cliente, só pedidos entregues e até 7 dias depois.
 */
class RatingService
{
    public const WINDOW_DAYS = 7;

    public function __construct(private readonly AuditLogger $audit) {}

    public function rate(User $customer, Order $order, int $storeRating, ?int $courierRating, ?string $comment): Rating
    {
        if ($order->status !== OrderStatus::Completed || $order->completed_at === null) {
            throw new ApiException('order_not_rateable', 'Só pode avaliar um pedido depois de o receber.', 409);
        }

        if ($order->completed_at->lt(now()->subDays(self::WINDOW_DAYS))) {
            throw new ApiException('rating_window_closed', 'O prazo para avaliar este pedido terminou.', 409);
        }

        $courierId = Delivery::query()
            ->where('order_id', $order->id)
            ->where('status', DeliveryStatus::Delivered->value)
            ->value('courier_id');

        if ($courierRating !== null && $courierId === null) {
            throw new ApiException('no_courier_to_rate', 'Este pedido não teve entregador para avaliar.', 422);
        }

        try {
            return DB::transaction(fn (): Rating => Rating::query()->create([
                'order_id' => $order->id,
                'user_id' => $customer->id,
                'store_id' => $order->store_id,
                'courier_id' => $courierRating !== null ? (int) $courierId : null,
                'store_rating' => $storeRating,
                'courier_rating' => $courierRating,
                'comment' => $comment !== null && trim($comment) !== '' ? trim($comment) : null,
                'created_at' => now(),
            ]));
        } catch (UniqueConstraintViolationException) {
            throw new ApiException('already_rated', 'Este pedido já foi avaliado.', 409);
        }
    }

    public function hideComment(User $staff, Rating $rating, string $reason): Rating
    {
        return DB::transaction(function () use ($staff, $rating, $reason): Rating {
            if ($rating->comment_hidden) {
                return $rating;
            }

            $rating->forceFill(['comment_hidden' => true, 'hidden_by' => $staff->id, 'hidden_at' => now()])->save();

            // O comentário original fica na base de dados; a auditoria diz quem o escondeu e porquê.
            $this->audit->record('rating.comment_hidden', $rating, [], ['reason' => $reason], $staff);

            return $rating;
        });
    }
}
