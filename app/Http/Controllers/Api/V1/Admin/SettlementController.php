<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\SettlementBatch;
use App\Models\SettlementLine;
use App\Models\User;
use App\Services\Settlements\SettlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Liquidações aos parceiros e aos entregadores (permissão settlements.manage).
 */
class SettlementController extends Controller
{
    public function __construct(private readonly SettlementService $settlements) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['kind' => ['sometimes', Rule::in(['store', 'courier'])]]);

        $batches = SettlementBatch::query()
            ->when(isset($data['kind']), fn ($q) => $q->where('kind', $data['kind']))
            ->withSum('lines as total_net_minor', 'net_minor')
            ->withCount('lines')
            ->latest('period_start')
            ->latest('id')
            ->limit(100)
            ->get();

        return ApiResponse::success($batches->map(fn (SettlementBatch $b): array => $this->summary($b))->all());
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();

        $data = $request->validate([
            'kind' => ['required', Rule::in(['store', 'courier'])],
            'week_start' => ['required', 'date_format:Y-m-d'],
        ]);

        $batch = $this->settlements->generate($admin, $data['kind'], $data['week_start']);

        return ApiResponse::created($this->detail($batch));
    }

    public function show(int $batch): JsonResponse
    {
        return ApiResponse::success($this->detail(SettlementBatch::query()->findOrFail($batch)));
    }

    public function export(int $batch): Response
    {
        $found = SettlementBatch::query()->findOrFail($batch);

        return response($this->settlements->csv($found), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="liquidacao-'.$found->kind.'-'.$found->period_start->toDateString().'.csv"',
        ]);
    }

    public function paid(Request $request, int $batch): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();

        $data = $request->validate(['reference' => ['required', 'string', 'min:3', 'max:100']]);

        $paid = $this->settlements->markPaid($admin, SettlementBatch::query()->findOrFail($batch), $data['reference']);

        return ApiResponse::success($this->detail($paid));
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(SettlementBatch $b): array
    {
        return [
            'id' => $b->id,
            'kind' => $b->kind,
            'period_start' => $b->period_start->toDateString(),
            'period_end' => $b->period_end->toDateString(),
            'status' => $b->status,
            'currency' => $b->currency,
            'lines' => (int) ($b->lines_count ?? $b->lines()->count()),
            'total_net_minor' => (int) ($b->total_net_minor ?? $b->lines()->sum('net_minor')),
            'payment_reference' => $b->payment_reference,
            'paid_at' => $b->paid_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(SettlementBatch $b): array
    {
        return $this->summary($b) + [
            'generated_at' => $b->generated_at->toIso8601String(),
            'lines_detail' => $b->lines()->orderBy('account_id')->get()->map(fn (SettlementLine $l): array => [
                'account_id' => $l->account_id,
                'orders_count' => $l->orders_count,
                'sales_minor' => $l->sales_minor,
                'commission_minor' => $l->commission_minor,
                'gross_minor' => $l->gross_minor,
                'cash_deducted_minor' => $l->cash_deducted_minor,
                'net_minor' => $l->net_minor,
            ])->all(),
        ];
    }
}
