<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $key
 * @property mixed $old_value
 * @property mixed $new_value
 * @property int|null $changed_by
 * @property string|null $reason
 * @property CarbonInterface $created_at
 */
class PlatformSettingChange extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['old_value' => 'json', 'new_value' => 'json', 'created_at' => 'immutable_datetime'];
    }
}
