<?php

namespace App\Providers;

use App\Contracts\PushSender;
use App\Contracts\SmsSender;
use App\Services\Notifications\ArrayPushSender;
use App\Services\Notifications\LogPushSender;
use App\Services\Sms\ArraySmsSender;
use App\Services\Sms\EsmsAfricaSmsSender;
use App\Services\Sms\FixedCodeSmsSender;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\MozeSmsSender;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(SmsSender::class, function ($app): SmsSender {
            $driver = (string) config('otp.sms_driver');

            return match ($driver) {
                'log' => new LogSmsSender($app->environment()),
                'array' => new ArraySmsSender,
                'fixed' => new FixedCodeSmsSender($app->environment()),
                'esms' => new EsmsAfricaSmsSender(
                    (string) config('services.esms.key'),
                    (string) config('services.esms.base_url'),
                    config('services.esms.sender_id'),
                ),
                'mozesms' => new MozeSmsSender(
                    (string) config('services.mozesms.key'),
                    (string) config('services.mozesms.secret'),
                    (string) config('services.mozesms.base_url'),
                    config('services.mozesms.sender_id'),
                ),
                default => throw new InvalidArgumentException("Unknown SMS driver [{$driver}]."),
            };
        });

        $this->app->singleton(PushSender::class, function (): PushSender {
            $driver = (string) config('notifications.push_driver');

            return match ($driver) {
                'log' => new LogPushSender,
                'array' => new ArrayPushSender,
                default => throw new InvalidArgumentException("Unknown push driver [{$driver}]."),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Uma consulta escondida num ciclo falha fora de produção, em vez de abrandar a app mais tarde.
        Model::preventLazyLoading(! $this->app->isProduction());

        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        // Per-number limits live in PhoneVerificationService; this one stops a
        // single client from spraying codes across many numbers.
        RateLimiter::for('otp', fn (Request $request) => Limit::perMinute(
            (int) config('otp.max_per_minute_per_ip'),
        )->by('otp|'.$request->ip()));

        // Registration, login and password reset endpoints, per IP address.
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(20)->by('auth|'.$request->ip()));

        // Catálogo público (sem sessão): por endereço IP.
        RateLimiter::for('catalog', fn (Request $request) => Limit::perMinute(120)->by('catalog|'.$request->ip()));

        // Cotações: o cliente pode pedir várias (mudar carrinho), mas não em rajada.
        RateLimiter::for('quotes', fn (Request $request) => Limit::perMinute(30)->by('quotes|'.$request->user()?->getAuthIdentifier()));

        // Pedidos: poucos por minuto por conta.
        RateLimiter::for('orders', fn (Request $request) => Limit::perMinute(10)->by('orders|'.$request->user()?->getAuthIdentifier()));

        // Iniciar pagamentos: poucas tentativas por minuto e conta.
        RateLimiter::for('payments', fn (Request $request) => Limit::perMinute(10)->by('payments|'.$request->user()?->getAuthIdentifier()));

        // Webhooks dos fornecedores: por IP, folgado.
        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(300)->by('webhooks|'.$request->ip()));

        // Envio de documentos: poucas tentativas por conta.
        // O entregador envia a posição a cada 30 s; 12 por minuto dá folga.
        RateLimiter::for('courier-location', fn (Request $request) => Limit::perMinute(12)->by('courier-location|'.$request->user()?->getAuthIdentifier()));

        // Tentar o código de entrega: o bloqueio de 5 tentativas é na entrega; isto trava automatismos.
        RateLimiter::for('delivery-code', fn (Request $request) => Limit::perMinute(10)->by('delivery-code|'.$request->user()?->getAuthIdentifier()));

        RateLimiter::for('uploads', fn (Request $request) => Limit::perHour(10)->by('uploads|'.$request->user()?->getAuthIdentifier()));
    }
}
