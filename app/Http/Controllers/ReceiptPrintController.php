<?php

namespace App\Http\Controllers;

use App\Models\Receipt;
use Illuminate\Contracts\View\View;

/**
 * Página imprimível do comprovativo (o navegador guarda-a em PDF se for preciso).
 */
class ReceiptPrintController extends Controller
{
    public function __invoke(Receipt $receipt): View
    {
        return view('receipts.print', ['receipt' => $receipt]);
    }
}
