<?php

namespace App\Services\Support;

use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\SupportTicket;
use App\Models\SupportTicketNote;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Pedidos de ajuda dos clientes sobre um pedido, tratados pela equipa.
 */
class TicketService
{
    /** Tickets por abrir de cada vez no mesmo pedido: evita inundar a equipa. */
    public const MAX_OPEN_PER_ORDER = 3;

    public function __construct(private readonly AuditLogger $audit) {}

    public function open(User $customer, Order $order, TicketCategory $category, string $description): SupportTicket
    {
        return DB::transaction(function () use ($customer, $order, $category, $description): SupportTicket {
            // Serializa os pedidos de ajuda do mesmo pedido para respeitar o limite.
            Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $open = SupportTicket::query()
                ->where('order_id', $order->id)
                ->whereIn('status', [TicketStatus::Open->value, TicketStatus::InProgress->value])
                ->count();

            if ($open >= self::MAX_OPEN_PER_ORDER) {
                throw new ApiException('too_many_open_tickets', 'Já tem pedidos de ajuda em aberto para este pedido. Aguarde a resposta da nossa equipa.', 429);
            }

            return SupportTicket::query()->create([
                'user_id' => $customer->id,
                'order_id' => $order->id,
                'category' => $category,
                'description' => trim($description),
                'status' => TicketStatus::Open,
            ]);
        });
    }

    public function addNote(User $staff, SupportTicket $ticket, string $body): SupportTicketNote
    {
        return DB::transaction(function () use ($staff, $ticket, $body): SupportTicketNote {
            $note = SupportTicketNote::query()->create([
                'ticket_id' => $ticket->id,
                'author_id' => $staff->id,
                'body' => trim($body),
                'created_at' => now(),
            ]);

            $this->audit->record('ticket.note_added', $ticket, [], ['note_id' => $note->id], $staff);

            return $note;
        });
    }

    public function changeStatus(User $staff, SupportTicket $ticket, TicketStatus $to, ?string $resolution): SupportTicket
    {
        return DB::transaction(function () use ($staff, $ticket, $to, $resolution): SupportTicket {
            /** @var SupportTicket $locked */
            $locked = SupportTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if ($from->isFinal()) {
                throw new ApiException('ticket_closed', 'Este pedido de ajuda já está fechado.', 409);
            }

            if ($to === $from) {
                return $locked;
            }

            if ($to === TicketStatus::Open) {
                throw new ApiException('invalid_ticket_transition', 'Um pedido de ajuda não volta a ficar por abrir.', 409);
            }

            $locked->forceFill([
                'status' => $to,
                'handled_by' => $staff->id,
                'resolution' => $to->isFinal() ? trim((string) $resolution) : null,
                'resolved_at' => $to->isFinal() ? now() : null,
            ])->save();

            $this->audit->record('ticket.status_changed', $locked, ['status' => $from->value], ['status' => $to->value], $staff);

            return $locked;
        });
    }
}
