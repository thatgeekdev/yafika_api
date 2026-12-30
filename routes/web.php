<?php

use App\Http\Controllers\MediaController;
use App\Http\Controllers\ReceiptPrintController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Páginas públicas exigidas pelas lojas de aplicações (Google Play).
Route::view('/privacidade', 'legal.privacy')->name('legal.privacy');
Route::view('/termos', 'legal.terms')->name('legal.terms');
Route::view('/eliminar-conta', 'legal.delete-account')->name('legal.delete-account');

// Comprovativo de pagamento imprimível. Só abre com o endereço assinado, que expira.
Route::get('/comprovativos/{receipt}', ReceiptPrintController::class)->middleware('signed')->name('receipts.print');

// Fotos guardadas na base de dados. Sem sessão nem cookies, para poderem ficar em cache.
Route::get('/media/{id}/{hash}', [MediaController::class, 'show'])
    ->whereNumber('id')
    ->where('hash', '[a-f0-9]{'.App\Models\MediaFile::HASH_IN_URL.'}')
    ->withoutMiddleware([
        Illuminate\Cookie\Middleware\EncryptCookies::class,
        Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
        Illuminate\Session\Middleware\StartSession::class,
        Illuminate\View\Middleware\ShareErrorsFromSession::class,
    ])
    ->name('media.show');
