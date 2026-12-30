<?php

namespace App\Models;

/**
 * Uma loja com os números do relatório de comissões a receber (ver
 * CommissionReceivableService::storesQuery). Só se lê; não se grava.
 *
 * @property int $orders_count
 * @property int $sales_minor
 * @property int $due_minor
 * @property int $received_minor
 * @property int $due_total_minor
 * @property int $received_total_minor
 * @property int $balance_minor
 */
class CommissionStoreRow extends Store
{
    protected $table = 'stores';
}
