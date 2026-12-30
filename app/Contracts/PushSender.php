<?php

namespace App\Contracts;

use App\Enums\PushResult;

/**
 * Envia um push a um dispositivo.
 *
 * Os dados são só identificadores (tipo, id do pedido); o texto e os dados nunca
 * levam o código de confirmação da entrega nem dados pessoais.
 */
interface PushSender
{
    /**
     * @param  array<string, string>  $data
     */
    public function send(string $token, string $title, string $body, array $data): PushResult;
}
