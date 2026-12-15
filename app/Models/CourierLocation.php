<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Ponto do histórico curto de posições. Só se acrescenta e apaga por antiguidade.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $delivery_id
 * @property string $latitude
 * @property string $longitude
 * @property CarbonInterface $recorded_at
 */
class CourierLocation extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['recorded_at' => 'immutable_datetime'];
    }
}
