<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $batch_id
 * @property string $account_type
 * @property int $account_id
 * @property int $orders_count
 * @property int $sales_minor
 * @property int $commission_minor
 * @property int $gross_minor
 * @property int $cash_deducted_minor
 * @property int $net_minor
 */
class SettlementLine extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $guarded = ['id'];
}
