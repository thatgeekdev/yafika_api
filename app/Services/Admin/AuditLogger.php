<?php

namespace App\Services\Admin;

use App\Http\Middleware\AssignRequestId;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Regista acções da administração. Chamado dentro da mesma transacção da
 * acção, para que ou ficam as duas ou nenhuma.
 */
class AuditLogger
{
    /**
     * Campos que nunca entram no antes/depois: segredos, documentos e
     * dados que não são precisos para reconstruir o que aconteceu.
     */
    private const REDACTED_KEYS = [
        'password', 'remember_token', 'token', 'otp', 'code', 'code_hash',
        'document_path', 'face_path',
    ];

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function record(
        string $action,
        ?Model $subject = null,
        array $before = [],
        array $after = [],
        ?User $actor = null,
    ): AuditLog {
        $actor ??= Auth::user() instanceof User ? Auth::user() : null;
        $request = request();

        return AuditLog::query()->create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'before' => $before === [] ? null : $this->clean($before),
            'after' => $after === [] ? null : $this->clean($after),
            'ip_address' => $request->ip(),
            'request_id' => $request->attributes->get(AssignRequestId::ATTRIBUTE),
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function clean(array $values): array
    {
        return array_diff_key($values, array_flip(self::REDACTED_KEYS));
    }
}
