<?php

namespace App\Enums;

enum PricingRuleStatus: string
{
    /** Em edição; ainda não afecta nenhuma cotação. Pode ser alterado ou apagado. */
    case Draft = 'draft';

    /** Publicada: imutável para sempre. Para mudar valores cria-se uma nova versão. */
    case Published = 'published';
}
