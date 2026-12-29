<?php

namespace App\Services\Sms;

use App\Contracts\SmsSender;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Envio real por SMS através da API da MozeSMS
 * (POST /sms/send, autenticação por X-API-Key e X-API-Secret).
 *
 * O número segue com o indicativo e sem "+" (ex.: 258841234567). Sem sender_id,
 * a MozeSMS usa o remetente por omissão da conta; um remetente próprio tem de
 * estar aprovado. O número e o texto nunca vão para os logs.
 */
class MozeSmsSender implements SmsSender
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $apiSecret,
        private readonly string $baseUrl,
        private readonly ?string $senderId = null,
        private readonly int $timeoutSeconds = 10,
    ) {
        if ($apiKey === '' || $apiSecret === '') {
            throw new RuntimeException('SMS_DRIVER=mozesms exige MOZESMS_API_KEY e MOZESMS_API_SECRET.');
        }
    }

    public function send(string $phone, string $message): void
    {
        $body = ['phone' => ltrim($phone, '+'), 'message' => $message];

        if ($this->senderId !== null && $this->senderId !== '') {
            $body['sender_id'] = $this->senderId;
        }

        $response = Http::withHeaders(['X-API-Key' => $this->apiKey, 'X-API-Secret' => $this->apiSecret])
            ->acceptJson()
            ->asJson()
            ->timeout($this->timeoutSeconds)
            ->post(rtrim($this->baseUrl, '/').'/sms/send', $body);

        if ($response->failed() || $response->json('success') === false) {
            Log::warning('Falha ao enviar SMS pela MozeSMS.', [
                'http_status' => $response->status(),
            ]);

            throw new RuntimeException('O envio do SMS falhou.');
        }
    }
}
