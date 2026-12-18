<?php

namespace App\Services\Sms;

use App\Contracts\SmsSender;
use LogicException;

/**
 * Só para testes em servidores de ensaio: não envia SMS nenhum, porque o código
 * é sempre o mesmo (OTP_FIXED_CODE) e quem testa já o conhece. Recusa-se a
 * correr em produção, onde um código conhecido deixaria qualquer pessoa criar
 * contas e recuperar palavras-passe.
 */
class FixedCodeSmsSender implements SmsSender
{
    public function __construct(private readonly string $environment)
    {
        self::guard($environment);
    }

    public static function guard(string $environment): void
    {
        if (! in_array($environment, ['local', 'staging', 'testing'], true)) {
            throw new LogicException('SMS_DRIVER=fixed só pode ser usado em local e staging.');
        }
    }

    public function send(string $phone, string $message): void
    {
        self::guard($this->environment);
    }
}
