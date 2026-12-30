<?php

use App\Contracts\SmsSender;
use App\Services\Sms\MozeSmsSender;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

function moze(?string $senderId = null): MozeSmsSender
{
    return new MozeSmsSender('mk_test', 'sk_test', 'https://api.mozesms.com', $senderId);
}

it('envia o SMS com os cabeçalhos da MozeSMS e o número sem +', function () {
    Http::fake(['api.mozesms.com/*' => Http::response(['success' => true, 'data' => ['id' => 1, 'status' => 'enviado']], 200)]);

    moze()->send('+258840000001', 'O seu código Yafika é 123456');

    Http::assertSent(function (Request $request) {
        return $request->url() === 'https://api.mozesms.com/sms/send'
            && $request->hasHeader('X-API-Key', 'mk_test')
            && $request->hasHeader('X-API-Secret', 'sk_test')
            && $request['phone'] === '258840000001'
            && $request['message'] === 'O seu código Yafika é 123456'
            && ! isset($request['sender_id']);
    });
});

it('envia o sender_id só quando está configurado', function () {
    Http::fake(['*' => Http::response(['success' => true], 200)]);

    moze('Yafika')->send('+258840000001', 'x');

    Http::assertSent(fn (Request $request) => $request['sender_id'] === 'Yafika');
});

it('falha sem expor número nem código quando a MozeSMS recusa', function () {
    Http::fake(['*' => Http::response(['success' => false, 'error' => 'Créditos insuficientes'], 402)]);
    Log::spy();

    expect(fn () => moze()->send('+258840000001', 'código 123456'))->toThrow(RuntimeException::class, 'O envio do SMS falhou.');

    Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context) {
        return ! str_contains(json_encode($context), '258840000001') && ! str_contains(json_encode($context), '123456');
    });
});

it('trata success false como erro mesmo com HTTP 200', function () {
    Http::fake(['*' => Http::response(['success' => false], 200)]);
    Log::spy();

    expect(fn () => moze()->send('+258840000001', 'x'))->toThrow(RuntimeException::class);
});

it('recusa-se a arrancar sem chave e segredo', function () {
    expect(fn () => new MozeSmsSender('', '', 'https://api.mozesms.com'))->toThrow(RuntimeException::class, 'MOZESMS_API_KEY');
    expect(fn () => new MozeSmsSender('mk', '', 'https://api.mozesms.com'))->toThrow(RuntimeException::class);
});

it('SMS_DRIVER=mozesms liga o driver da MozeSMS', function () {
    config(['otp.sms_driver' => 'mozesms', 'services.mozesms.key' => 'mk', 'services.mozesms.secret' => 'sk', 'services.mozesms.base_url' => 'https://api.mozesms.com']);
    app()->forgetInstance(SmsSender::class);

    expect(app(SmsSender::class))->toBeInstanceOf(MozeSmsSender::class);
});

it('aceita uma resposta 2xx que não traz o campo success', function () {
    Http::fake(['*' => Http::response(['id' => 'msg_1', 'status' => 'pendente', 'queued' => true], 200)]);

    moze()->send('+258840000001', 'x');

    Http::assertSentCount(1);
});
