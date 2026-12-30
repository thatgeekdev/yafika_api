<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\SettingKey;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\PlatformSettingChange;
use App\Models\User;
use App\Services\Admin\PlatformSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Configurações da plataforma (permissão settings.manage).
 */
class SettingController extends Controller
{
    public function __construct(private readonly PlatformSettings $settings) {}

    public function index(): JsonResponse
    {
        return ApiResponse::success($this->settings->all());
    }

    public function update(Request $request, string $key): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $setting = SettingKey::tryFrom($key) ?? abort(404);

        $data = $request->validate([
            'value' => ['present', 'nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $this->settings->set($admin, $setting, $data['value'] === null ? null : (int) $data['value'], $data['reason'] ?? null);

        return ApiResponse::success(collect($this->settings->all())->firstWhere('key', $setting->value));
    }

    public function history(string $key): JsonResponse
    {
        $setting = SettingKey::tryFrom($key) ?? abort(404);

        $rows = PlatformSettingChange::query()
            ->where('key', $setting->value)
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (PlatformSettingChange $c): array => [
                'old_value' => $c->old_value,
                'new_value' => $c->new_value,
                'changed_by' => $c->changed_by,
                'reason' => $c->reason,
                'created_at' => $c->created_at->toIso8601String(),
            ]);

        return ApiResponse::success($rows->all());
    }
}
