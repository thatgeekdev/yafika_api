<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Numerário entregue à Yafika por um entregador. Só se acrescenta.
 *
 * @property int $id
 * @property int $courier_id
 * @property int $amount_minor
 * @property string $currency
 * @property int $received_by
 * @property int|null $reversal_of_id
 * @property string|null $note
 * @property CarbonInterface $created_at
 */
class CashRemittance extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}
