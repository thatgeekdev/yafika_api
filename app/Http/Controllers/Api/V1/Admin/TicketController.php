<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\SupportTicket;
use App\Models\SupportTicketNote;
use App\Models\User;
use App\Services\Support\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Fila de pedidos de ajuda da equipa (permissão tickets.manage).
 */
class TicketController extends Controller
{
    public function __construct(private readonly TicketService $tickets) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', 'array', 'max:4'],
            'status.*' => [Rule::in(TicketStatus::values())],
            'order_id' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $paginator = SupportTicket::query()
            ->with('order:id,number')
            ->whereIn('status', $data['status'] ?? [TicketStatus::Open->value, TicketStatus::InProgress->value])
            ->when(isset($data['order_id']), fn ($q) => $q->where('order_id', $data['order_id']))
            // A fila: os mais antigos primeiro.
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate((int) ($data['per_page'] ?? 20), page: (int) ($data['page'] ?? 1));

        return ApiResponse::success(
            $paginator->getCollection()->map(fn (SupportTicket $t): array => $this->present($t))->all(),
            ['page' => $paginator->currentPage(), 'per_page' => $paginator->perPage(), 'total' => $paginator->total()],
        );
    }

    public function show(int $ticket): JsonResponse
    {
        $found = SupportTicket::query()->with(['order:id,number', 'customer:id,name,phone', 'notes.author:id,name'])->findOrFail($ticket);

        return ApiResponse::success($this->present($found) + [
            'customer' => ['id' => $found->user_id, 'name' => $found->customer->name, 'phone' => $found->customer->phone],
            'notes' => $found->notes->sortBy('id')->map(fn (SupportTicketNote $n): array => [
                'id' => $n->id,
                'author' => $n->author->name,
                'body' => $n->body,
                'created_at' => $n->created_at->toIso8601String(),
            ])->values()->all(),
        ]);
    }

    public function note(Request $request, int $ticket): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'min:2', 'max:1000']]);

        /** @var User $staff */
        $staff = $request->user();

        $note = $this->tickets->addNote($staff, SupportTicket::query()->findOrFail($ticket), $data['body']);

        return ApiResponse::created(['id' => $note->id, 'body' => $note->body, 'created_at' => $note->created_at->toIso8601String()]);
    }

    public function status(Request $request, int $ticket): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([TicketStatus::InProgress->value, TicketStatus::Resolved->value, TicketStatus::Closed->value])],
            // Ao fechar, diz-se ao cliente o que se fez.
            'resolution' => [Rule::requiredIf(fn (): bool => in_array($request->input('status'), [TicketStatus::Resolved->value, TicketStatus::Closed->value], true)), 'nullable', 'string', 'min:3', 'max:1000'],
        ]);

        /** @var User $staff */
        $staff = $request->user();

        $updated = $this->tickets->changeStatus($staff, SupportTicket::query()->findOrFail($ticket), TicketStatus::from($data['status']), $data['resolution'] ?? null);

        return ApiResponse::success($this->present($updated->load('order:id,number')));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(SupportTicket $t): array
    {
        return [
            'id' => $t->id,
            'order_id' => $t->order_id,
            'order_number' => $t->order->number,
            'category' => $t->category->value,
            'description' => $t->description,
            'status' => $t->status->value,
            'resolution' => $t->resolution,
            'handled_by' => $t->handled_by,
            'created_at' => $t->created_at->toIso8601String(),
            'resolved_at' => $t->resolved_at?->toIso8601String(),
        ];
    }
}
