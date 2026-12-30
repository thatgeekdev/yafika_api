<?php

namespace App\Services\Admin;

use App\Enums\SettingKey;
use App\Exceptions\ApiException;
use App\Models\PlatformSetting;
use App\Models\PlatformSettingChange;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Lê e muda as configurações da plataforma. Ler: o valor gravado, ou o valor por omissão do ficheiro
 * de configuração. Mudar: valida o intervalo, grava e deixa o histórico e a auditoria.
 */
class PlatformSettings
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function int(SettingKey $key): ?int
    {
        $row = PlatformSetting::query()->find($key->value);
        $value = $row !== null ? $row->value : config($key->configKey());

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * @return list<array{key: string, label: string, value: int|null, default: int|null, customised: bool, nullable: bool, min: int, max: int}>
     */
    public function all(): array
    {
        $rows = PlatformSetting::query()->get()->keyBy('key');

        return array_map(function (SettingKey $key) use ($rows): array {
            $default = config($key->configKey());

            return [
                'key' => $key->value,
                'label' => $key->label(),
                'value' => $this->int($key),
                'default' => is_numeric($default) ? (int) $default : null,
                'customised' => $rows->has($key->value),
                'nullable' => $key->nullable(),
                'min' => $key->min(),
                'max' => $key->max(),
            ];
        }, SettingKey::cases());
    }

    public function set(User $admin, SettingKey $key, ?int $value, ?string $reason = null): void
    {
        if ($value === null && ! $key->nullable()) {
            throw new ApiException('setting_required', 'Esta configuração não pode ficar vazia.', 422);
        }

        if ($value !== null && ($value < $key->min() || $value > $key->max())) {
            throw new ApiException(
                'setting_out_of_range',
                'O valor tem de estar entre '.$key->min().' e '.$key->max().'.',
                422,
                ['min' => $key->min(), 'max' => $key->max()],
            );
        }

        DB::transaction(function () use ($admin, $key, $value, $reason): void {
            $old = $this->int($key);

            if ($old === $value && PlatformSetting::query()->whereKey($key->value)->exists()) {
                return;
            }

            PlatformSetting::query()->updateOrCreate(
                ['key' => $key->value],
                ['value' => $value, 'updated_by' => $admin->id],
            );

            $change = PlatformSettingChange::query()->create([
                'key' => $key->value,
                'old_value' => $old,
                'new_value' => $value,
                'changed_by' => $admin->id,
                'reason' => $reason,
                'created_at' => now(),
            ]);

            $this->audit->record('setting.changed', $change, ['value' => $old], ['value' => $value, 'key' => $key->value], $admin);
        });
    }
}
