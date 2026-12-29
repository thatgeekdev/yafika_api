<?php

namespace App\Services\Auth;

use App\Contracts\SmsSender;
use App\Enums\OtpPurpose;
use App\Exceptions\ApiException;
use App\Models\PhoneVerification;
use App\Services\Sms\FixedCodeSmsSender;
use Illuminate\Support\Facades\DB;

/**
 * Issues and checks the one-time codes sent by SMS.
 *
 * Security properties (covered by tests):
 * - the code is stored only as an HMAC bound to phone and purpose;
 * - a new code replaces every previous unused code for the same purpose;
 * - codes expire after otp.ttl_minutes;
 * - after otp.max_attempts wrong guesses the code is dead, even if the right
 *   code is then sent (the attempt counter is incremented atomically);
 * - a number cannot receive more than otp.max_per_hour codes per hour, nor a
 *   new code within otp.resend_cooldown_seconds of the previous one.
 */
class PhoneVerificationService
{
    public function __construct(private readonly SmsSender $sms) {}

    /**
     * Sends a new code. Throws a 429 ApiException when the number is rate limited.
     */
    public function send(string $phone, OtpPurpose $purpose, ?string $ipAddress = null): void
    {
        $this->ensureNotRateLimited($phone, $purpose);

        $code = $this->generateCode();

        DB::transaction(function () use ($phone, $purpose, $code, $ipAddress) {
            PhoneVerification::query()
                ->where('phone', $phone)
                ->where('purpose', $purpose)
                ->usable()
                ->update(['invalidated_at' => now()]);

            PhoneVerification::query()->create([
                'phone' => $phone,
                'purpose' => $purpose,
                'code_hash' => $this->hash($phone, $purpose, $code),
                'expires_at' => now()->addMinutes($this->ttlMinutes()),
                'ip_address' => $ipAddress,
            ]);
        });

        $this->sms->send($phone, $this->message($code));
    }

    /**
     * Consumes the code if it is right. Throws a 422/429 ApiException otherwise.
     */
    public function verify(string $phone, OtpPurpose $purpose, string $code): void
    {
        $verification = PhoneVerification::query()
            ->where('phone', $phone)
            ->where('purpose', $purpose)
            ->usable()
            ->latest('id')
            ->first();

        if ($verification === null) {
            throw $this->invalidCode();
        }

        $maxAttempts = $this->maxAttempts();

        // Atomic: two parallel guesses cannot both slip under the limit.
        $counted = PhoneVerification::query()
            ->whereKey($verification->id)
            ->where('attempts', '<', $maxAttempts)
            ->increment('attempts');

        if ($counted === 0) {
            throw $this->tooManyAttempts();
        }

        if (! hash_equals($verification->code_hash, $this->hash($phone, $purpose, $code))) {
            $remaining = $maxAttempts - ($verification->attempts + 1);

            throw $remaining <= 0
                ? $this->tooManyAttempts()
                : $this->invalidCode(['remaining_attempts' => $remaining]);
        }

        $consumed = PhoneVerification::query()
            ->whereKey($verification->id)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        if ($consumed === 0) {
            throw $this->invalidCode();
        }
    }

    public function ttlMinutes(): int
    {
        return (int) config('otp.ttl_minutes');
    }

    public function resendCooldownSeconds(): int
    {
        return (int) config('otp.resend_cooldown_seconds');
    }

    private function ensureNotRateLimited(string $phone, OtpPurpose $purpose): void
    {
        $cooldown = $this->resendCooldownSeconds();

        $last = PhoneVerification::query()
            ->where('phone', $phone)
            ->where('purpose', $purpose)
            ->latest('id')
            ->first();

        if ($last !== null) {
            $elapsed = (int) $last->created_at->diffInSeconds(now(), absolute: true);

            if ($elapsed < $cooldown) {
                $wait = $cooldown - $elapsed;

                throw new ApiException(
                    'otp_cooldown',
                    "Aguarde {$wait} segundos antes de pedir um novo código.",
                    429,
                    ['retry_after' => $wait],
                );
            }
        }

        $windowStart = now()->subHour();

        $sentLastHour = PhoneVerification::query()
            ->where('phone', $phone)
            ->where('created_at', '>', $windowStart)
            ->orderBy('created_at')
            ->get(['created_at']);

        if ($sentLastHour->count() >= (int) config('otp.max_per_hour')) {
            $oldest = $sentLastHour->first()->created_at;
            $wait = max(1, (int) now()->diffInSeconds($oldest->copy()->addHour(), absolute: true));

            throw new ApiException(
                'otp_limit_reached',
                'Foram pedidos demasiados códigos para este número. Tente novamente mais tarde.',
                429,
                ['retry_after' => $wait],
            );
        }
    }

    private function generateCode(): string
    {
        $length = (int) config('otp.length');

        // Servidores de ensaio: código conhecido de todos os testadores (nunca em produção).
        if (config('otp.sms_driver') === 'fixed') {
            FixedCodeSmsSender::guard(app()->environment());

            return str_pad(substr((string) config('otp.fixed_code'), 0, $length), $length, '0', STR_PAD_LEFT);
        }

        return str_pad((string) random_int(0, (10 ** $length) - 1), $length, '0', STR_PAD_LEFT);
    }

    private function hash(string $phone, OtpPurpose $purpose, string $code): string
    {
        return hash_hmac('sha256', $phone.'|'.$purpose->value.'|'.$code, (string) config('app.key'));
    }

    private function message(string $code): string
    {
        // Curto de propósito: com acentos um SMS tem 70 caracteres; mais do que isso conta como dois.
        return "Yafika: código {$code}. Válido {$this->ttlMinutes()} min. Não o partilhe.";
    }

    private function maxAttempts(): int
    {
        return (int) config('otp.max_attempts');
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function invalidCode(array $details = []): ApiException
    {
        return new ApiException(
            'otp_invalid',
            'O código é inválido ou expirou. Verifique ou peça um novo código.',
            422,
            $details,
        );
    }

    private function tooManyAttempts(): ApiException
    {
        return new ApiException(
            'otp_too_many_attempts',
            'Demasiadas tentativas com este código. Peça um novo código.',
            429,
        );
    }
}
