<?php

namespace App\Enums;

enum PushResult: string
{
    case Sent = 'sent';
    /** O fornecedor diz que o token já não existe: apaga-se. */
    case InvalidToken = 'invalid_token';
    /** Falha passageira: tenta-se de novo. */
    case Failed = 'failed';
}
