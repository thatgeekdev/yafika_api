<?php

use App\Http\Controllers\Api\V1\Admin\CashController;
use App\Http\Controllers\Api\V1\Admin\DispatchController;
use App\Http\Controllers\Api\V1\Admin\IndicatorController;
use App\Http\Controllers\Api\V1\Admin\InterventionController;
use App\Http\Controllers\Api\V1\Admin\OrderMonitorController;
use App\Http\Controllers\Api\V1\Admin\RatingController;
use App\Http\Controllers\Api\V1\Admin\RefundController;
use App\Http\Controllers\Api\V1\Admin\SettingController;
use App\Http\Controllers\Api\V1\Admin\SettlementController;
use App\Http\Controllers\Api\V1\Admin\TicketController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\OtpController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Auth\ResetPasswordController;
use App\Http\Controllers\Api\V1\Catalog\MenuController;
use App\Http\Controllers\Api\V1\Catalog\StoreController;
use App\Http\Controllers\Api\V1\Courier\DeliveryController as CourierDeliveryController;
use App\Http\Controllers\Api\V1\Courier\EarningsController;
use App\Http\Controllers\Api\V1\Courier\OfferController;
use App\Http\Controllers\Api\V1\Courier\OnboardingController;
use App\Http\Controllers\Api\V1\Courier\PresenceController;
use App\Http\Controllers\Api\V1\DirectPaymentController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Me\AddressController;
use App\Http\Controllers\Api\V1\Me\AvatarController;
use App\Http\Controllers\Api\V1\Me\DeviceController;
use App\Http\Controllers\Api\V1\Me\NotificationController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\OrderDeliveryController;
use App\Http\Controllers\Api\V1\OrderIssueController;
use App\Http\Controllers\Api\V1\OrderRatingController;
use App\Http\Controllers\Api\V1\Partner\OrderController as PartnerOrderController;
use App\Http\Controllers\Api\V1\Partner\ReportController as PartnerReportController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PaymentWebhookController;
use App\Http\Controllers\Api\V1\QuoteController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 routes — prefix /api/v1, names api.v1.*
|--------------------------------------------------------------------------
*/

Route::get('health', HealthController::class)->name('health');

// Catálogo público: qualquer pessoa vê lojas e menus antes de criar conta.
Route::middleware('throttle:catalog')->group(function () {
    Route::get('stores', [StoreController::class, 'index'])->name('stores.index');
    Route::get('stores/{store}', [StoreController::class, 'show'])->whereNumber('store')->name('stores.show');
    Route::get('stores/{store}/menu', [MenuController::class, 'show'])->whereNumber('store')->name('stores.menu');
});

// Fornecedores de pagamento chamam aqui sem sessão: a autenticidade verifica-se pela assinatura.
Route::post('webhooks/payments/{provider}', PaymentWebhookController::class)->middleware('throttle:webhooks')->name('webhooks.payments');

Route::prefix('auth')->name('auth.')->group(function () {
    Route::post('otp', OtpController::class)->middleware('throttle:otp')->name('otp');

    Route::middleware('throttle:auth')->group(function () {
        Route::post('register', RegisterController::class)->name('register');
        Route::post('login', LoginController::class)->name('login');
        Route::post('password/reset', ResetPasswordController::class)->name('password.reset');
    });

    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        Route::post('logout', [LogoutController::class, 'current'])->name('logout');
        Route::post('logout-all', [LogoutController::class, 'all'])->name('logout-all');
    });
});

/*
| Everything below needs a valid token from an account that is not suspended.
| tests/Feature/Security/RouteProtectionTest.php fails if a new route forgets it.
*/
Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('me', [MeController::class, 'show'])->name('me.show');
    Route::patch('me', [MeController::class, 'update'])->name('me.update');

    Route::post('me/avatar', [AvatarController::class, 'store'])->middleware('throttle:20,1')->name('me.avatar.store');
    Route::delete('me/avatar', [AvatarController::class, 'destroy'])->name('me.avatar.destroy');
    Route::post('me/devices', [DeviceController::class, 'store'])->name('me.devices.store');
    Route::delete('me/devices', [DeviceController::class, 'destroy'])->name('me.devices.destroy');
    Route::get('me/notifications', [NotificationController::class, 'index'])->name('me.notifications.index');
    Route::post('me/notifications/read-all', [NotificationController::class, 'readAll'])->name('me.notifications.read-all');
    Route::post('me/notifications/{notification}/read', [NotificationController::class, 'read'])->name('me.notifications.read');
    Route::apiResource('me/addresses', AddressController::class)
        ->parameters(['addresses' => 'address'])
        ->whereNumber('address')
        ->names('me.addresses');

    Route::post('quotes', [QuoteController::class, 'store'])->middleware('throttle:quotes')->name('quotes.store');
    Route::get('quotes/{quote}', [QuoteController::class, 'show'])->name('quotes.show');

    Route::post('orders', [OrderController::class, 'store'])->middleware('throttle:orders')->name('orders.store');
    Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('orders/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('orders.show');
    Route::get('orders/{order}/delivery', [OrderDeliveryController::class, 'show'])->whereNumber('order')->name('orders.delivery');
    Route::post('orders/{order}/payments', [PaymentController::class, 'store'])->middleware('throttle:payments')->whereNumber('order')->name('orders.payments.store');
    Route::post('orders/{order}/payment-reference', [DirectPaymentController::class, 'reference'])->middleware('throttle:payments')->whereNumber('order')->name('orders.payment-reference');
    Route::get('orders/{order}/receipts', [DirectPaymentController::class, 'receipts'])->whereNumber('order')->name('orders.receipts');
    Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->whereNumber('order')->name('orders.cancel');
    Route::get('orders/{order}/rating', [OrderRatingController::class, 'show'])->whereNumber('order')->name('orders.rating.show');
    Route::post('orders/{order}/rating', [OrderRatingController::class, 'store'])->middleware('throttle:10,1')->whereNumber('order')->name('orders.rating.store');
    Route::get('orders/{order}/issues', [OrderIssueController::class, 'index'])->whereNumber('order')->name('orders.issues.index');
    Route::post('orders/{order}/issues', [OrderIssueController::class, 'store'])->middleware('throttle:10,1')->whereNumber('order')->name('orders.issues.store');

    Route::prefix('partner')->name('partner.')->group(function () {
        Route::get('orders', [PartnerOrderController::class, 'index'])->name('orders.index');
        Route::get('orders/{order}', [PartnerOrderController::class, 'show'])->whereNumber('order')->name('orders.show');
        Route::post('orders/{order}/accept', [PartnerOrderController::class, 'accept'])->whereNumber('order')->name('orders.accept');
        Route::post('orders/{order}/reject', [PartnerOrderController::class, 'reject'])->whereNumber('order')->name('orders.reject');
        Route::post('orders/{order}/preparing', [PartnerOrderController::class, 'preparing'])->whereNumber('order')->name('orders.preparing');
        Route::post('orders/{order}/ready', [PartnerOrderController::class, 'ready'])->whereNumber('order')->name('orders.ready');
        Route::get('reports/sales', [PartnerReportController::class, 'sales'])->name('reports.sales');
        Route::get('reports/statement', [PartnerReportController::class, 'statement'])->name('reports.statement');
    });

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::middleware('can:orders.monitor')->group(function () {
            Route::get('orders', [OrderMonitorController::class, 'index'])->name('orders.index');
            Route::get('orders/{order}', [OrderMonitorController::class, 'show'])->whereNumber('order')->name('orders.show');
        });

        Route::get('indicators', [IndicatorController::class, 'index'])->middleware('can:orders.monitor')->name('indicators');

        Route::middleware('can:orders.intervene')->group(function () {
            Route::post('orders/{order}/cancel', [InterventionController::class, 'cancel'])->whereNumber('order')->name('orders.cancel');
            Route::post('deliveries/{delivery}/reassign', [InterventionController::class, 'reassign'])->whereNumber('delivery')->name('deliveries.reassign');
            Route::post('deliveries/{delivery}/mark-failed', [InterventionController::class, 'markFailed'])->whereNumber('delivery')->name('deliveries.mark-failed');
        });

        Route::middleware('can:tickets.manage')->group(function () {
            Route::get('tickets', [TicketController::class, 'index'])->name('tickets.index');
            Route::get('tickets/{ticket}', [TicketController::class, 'show'])->whereNumber('ticket')->name('tickets.show');
            Route::post('tickets/{ticket}/notes', [TicketController::class, 'note'])->whereNumber('ticket')->name('tickets.note');
            Route::put('tickets/{ticket}/status', [TicketController::class, 'status'])->whereNumber('ticket')->name('tickets.status');
        });

        Route::middleware('can:ratings.moderate')->group(function () {
            Route::get('ratings', [RatingController::class, 'index'])->name('ratings.index');
            Route::post('ratings/{rating}/hide-comment', [RatingController::class, 'hide'])->whereNumber('rating')->name('ratings.hide');
        });

        Route::middleware('can:settlements.manage')->group(function () {
            Route::get('settlements', [SettlementController::class, 'index'])->name('settlements.index');
            Route::post('settlements', [SettlementController::class, 'store'])->name('settlements.store');
            Route::get('settlements/{batch}', [SettlementController::class, 'show'])->whereNumber('batch')->name('settlements.show');
            Route::get('settlements/{batch}/export', [SettlementController::class, 'export'])->whereNumber('batch')->name('settlements.export');
            Route::post('settlements/{batch}/paid', [SettlementController::class, 'paid'])->whereNumber('batch')->name('settlements.paid');
        });

        Route::middleware('can:settings.manage')->group(function () {
            Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
            Route::put('settings/{key}', [SettingController::class, 'update'])->name('settings.update');
            Route::get('settings/{key}/history', [SettingController::class, 'history'])->name('settings.history');
        });

        Route::middleware('can:cash.manage')->group(function () {
            Route::get('couriers/{courier}/cash', [CashController::class, 'show'])->whereNumber('courier')->name('couriers.cash.show');
            Route::post('couriers/{courier}/cash-remittances', [CashController::class, 'store'])->whereNumber('courier')->name('couriers.cash.store');
            Route::post('cash-remittances/{remittance}/reverse', [CashController::class, 'reverse'])->whereNumber('remittance')->name('cash.reverse');
        });

        Route::middleware('can:deliveries.dispatch')->group(function () {
            Route::get('deliveries', [DispatchController::class, 'deliveries'])->name('deliveries.index');
            Route::get('couriers/online', [DispatchController::class, 'couriers'])->name('couriers.online');
            Route::post('deliveries/{delivery}/unlock-code', [DispatchController::class, 'unlockCode'])->whereNumber('delivery')->name('deliveries.unlock-code');
            Route::post('deliveries/{delivery}/offer', [DispatchController::class, 'offer'])->whereNumber('delivery')->name('deliveries.offer');
        });

        Route::post('payments/{payment}/refunds', [RefundController::class, 'store'])->middleware(['can:payments.refund', 'throttle:payments'])->whereNumber('payment')->name('payments.refunds.store');
    });

    Route::prefix('courier')->name('courier.')->group(function () {
        Route::get('onboarding', [OnboardingController::class, 'show'])->name('onboarding.show');
        Route::get('deliveries/active', [CourierDeliveryController::class, 'active'])->name('deliveries.active');
        Route::post('deliveries/{delivery}/arrived-store', [CourierDeliveryController::class, 'arrivedStore'])->whereNumber('delivery')->name('deliveries.arrived-store');
        Route::post('deliveries/{delivery}/picked-up', [CourierDeliveryController::class, 'pickedUp'])->whereNumber('delivery')->name('deliveries.picked-up');
        Route::post('deliveries/{delivery}/arrived-destination', [CourierDeliveryController::class, 'arrivedDestination'])->whereNumber('delivery')->name('deliveries.arrived-destination');
        Route::post('deliveries/{delivery}/complete', [CourierDeliveryController::class, 'complete'])->middleware('throttle:delivery-code')->whereNumber('delivery')->name('deliveries.complete');
        Route::post('deliveries/{delivery}/fail', [CourierDeliveryController::class, 'fail'])->whereNumber('delivery')->name('deliveries.fail');
        Route::get('earnings', [EarningsController::class, 'show'])->name('earnings');
        Route::get('cash', [EarningsController::class, 'cash'])->name('cash');
        Route::get('offers', [OfferController::class, 'index'])->name('offers.index');
        Route::post('offers/{offer}/accept', [OfferController::class, 'accept'])->whereNumber('offer')->name('offers.accept');
        Route::post('offers/{offer}/decline', [OfferController::class, 'decline'])->whereNumber('offer')->name('offers.decline');
        Route::get('status', [PresenceController::class, 'show'])->name('status.show');
        Route::post('status', [PresenceController::class, 'update'])->name('status.update');
        Route::post('location', [PresenceController::class, 'location'])->middleware('throttle:courier-location')->name('location');
        Route::post('onboarding', [OnboardingController::class, 'store'])->middleware('throttle:uploads')->name('onboarding.store');
    });
});
