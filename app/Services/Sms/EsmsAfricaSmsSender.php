<?php

namespace App\Services\Sms;

use App\Contracts\SmsSender;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Envio real por SMS através da API REST do eSMS Africa
 * (POST /api/messages/send, autenticação Bearer).
 *
 * Chaves "esms_test_" não enviam SMS nem cobram saldo: servem para ensaiar a ligação.
 * O número do destinatário e o texto nunca vão para os logs.
 */
class EsmsAfricaSmsSender implements SmsSender
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $baseUrl,
        private readonly ?string $senderId = null,
        private readonly int $timeoutSeconds = 10,
    ) {
        if ($apiKey === '') {
            throw new RuntimeException('SMS_DRIVER=esms exige ESMS_API_KEY.');
        }
    }

    public function send(string $phone, string $message): void
    {
        $body = ['to' => $phone, 'text' => $message];

        if ($this->senderId !== null && $this->senderId !== '') {
            $body['sender_id'] = $this->senderId;
        }

        $response = Http::withToken($this->apiKey)
            ->acceptJson()
            ->timeout($this->timeoutSeconds)
            ->post(rtrim($this->baseUrl, '/').'/api/messages/send', $body);

        if ($response->failed() || $response->json('status') === 'failed') {
            Log::warning('Falha ao enviar SMS pelo eSMS Africa.', [
                'http_status' => $response->status(),
                'code' => $response->json('error.code'),
                'provider_request_id' => $response->json('error.request_id'),
            ]);

            throw new RuntimeException('O envio do SMS falhou.');
        }
    }
}
