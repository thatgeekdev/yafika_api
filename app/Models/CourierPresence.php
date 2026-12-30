<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Se o entregador está online e onde foi visto pela última vez.
 *
 * @property int $user_id
 * @property bool $is_online
 * @property string|null $latitude
 * @property string|null $longitude
 * @property CarbonInterface|null $located_at
 * @property CarbonInterface|null $online_since
 */
class CourierPresence extends Model
{
    protected $table = 'courier_presence';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    /** @var list<string> */
    protected $guarded = [];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'is_online' => 'boolean',
            'located_at' => 'immutable_datetime',
            'online_since' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
