<?php

use App\Contracts\SmsSender;
use App\Services\Sms\EsmsAfricaSmsSender;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

function esms(?string $senderId = null): EsmsAfricaSmsSender
{
    return new EsmsAfricaSmsSender('esms_test_abc', 'https://sms.esmsafrica.io', $senderId);
}

it('envia o SMS com a chave Bearer e o corpo da API', function () {
    Http::fake(['sms.esmsafrica.io/*' => Http::response(['id' => 'test_1', 'status' => 'queued'], 200)]);

    esms()->send('+258840000001', 'O seu código Yafika é 123456');

    Http::assertSent(function (Request $request) {
        return $request->url() === 'https://sms.esmsafrica.io/api/messages/send'
            && $request->hasHeader('Authorization', 'Bearer esms_test_abc')
            && $request['to'] === '+258840000001'
            && $request['text'] === 'O seu código Yafika é 123456'
            && ! isset($request['sender_id']);
    });
});

it('envia o sender_id só quando está configurado', function () {
    Http::fake(['*' => Http::response(['status' => 'submitted'], 200)]);

    esms('Yafika')->send('+258840000001', 'x');

    Http::assertSent(fn (Request $request) => $request['sender_id'] === 'Yafika');
});

it('falha sem expor número nem código quando o fornecedor recusa', function () {
    Http::fake(['*' => Http::response(['error' => ['code' => 'insufficient_balance', 'message' => 'x', 'request_id' => 'r1']], 402)]);
    Log::spy();

    expect(fn () => esms()->send('+258840000001', 'código 123456'))->toThrow(RuntimeException::class, 'O envio do SMS falhou.');

    Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context) {
        return ! str_contains(json_encode($context), '258840000001') && ! str_contains(json_encode($context), '123456');
    });
});

it('trata status failed como erro mesmo com HTTP 200', function () {
    Http::fake(['*' => Http::response(['status' => 'failed'], 200)]);
    Log::spy();

    expect(fn () => esms()->send('+258840000001', 'x'))->toThrow(RuntimeException::class);
});

it('recusa-se a arrancar sem ESMS_API_KEY', function () {
    expect(fn () => new EsmsAfricaSmsSender('', 'https://sms.esmsafrica.io'))->toThrow(RuntimeException::class, 'ESMS_API_KEY');
});

it('SMS_DRIVER=esms liga o driver do eSMS Africa', function () {
    config(['otp.sms_driver' => 'esms', 'services.esms.key' => 'esms_test_abc', 'services.esms.base_url' => 'https://sms.esmsafrica.io']);
    app()->forgetInstance(SmsSender::class);

    expect(app(SmsSender::class))->toBeInstanceOf(EsmsAfricaSmsSender::class);
});
