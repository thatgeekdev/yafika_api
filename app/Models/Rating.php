<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $order_id
 * @property int $user_id
 * @property int $store_id
 * @property int|null $courier_id
 * @property int $store_rating
 * @property int|null $courier_rating
 * @property string|null $comment
 * @property bool $comment_hidden
 * @property int|null $hidden_by
 * @property CarbonInterface|null $hidden_at
 * @property CarbonInterface $created_at
 */
class Rating extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['comment_hidden' => 'boolean', 'hidden_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
