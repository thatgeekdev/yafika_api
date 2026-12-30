<?php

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
