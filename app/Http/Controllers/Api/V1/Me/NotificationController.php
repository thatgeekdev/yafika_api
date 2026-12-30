<?php

namespace App\Http\Controllers\Api\V1\Me;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /me/notifications — a central de notificações da conta.
 */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'unread' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $user = $this->user($request);

        $paginator = UserNotification::query()
            ->where('user_id', $user->id)
            ->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($data['per_page'] ?? 20), page: (int) ($data['page'] ?? 1));

        return ApiResponse::success(
            $paginator->getCollection()->map(fn (UserNotification $n): array => $this->present($n))->all(),
            [
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'unread_count' => UserNotification::query()->where('user_id', $user->id)->whereNull('read_at')->count(),
            ],
        );
    }

    public function read(Request $request, string $notification): JsonResponse
    {
        $found = UserNotification::query()->where('user_id', $this->user($request)->id)->findOrFail($notification);

        if ($found->read_at === null) {
            $found->forceFill(['read_at' => now()])->save();
        }

        return ApiResponse::success($this->present($found));
    }

    public function readAll(Request $request): JsonResponse
    {
        $count = UserNotification::query()
            ->where('user_id', $this->user($request)->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return ApiResponse::success(['marked' => $count]);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(UserNotification $n): array
    {
        return [
            'id' => $n->id,
            'type' => $n->type,
            'title' => $n->title,
            'body' => $n->body,
            'data' => $n->data ?? (object) [],
            'read_at' => $n->read_at?->toIso8601String(),
            'created_at' => $n->created_at->toIso8601String(),
        ];
    }
}
