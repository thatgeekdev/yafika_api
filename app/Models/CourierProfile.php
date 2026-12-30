<?php

namespace App\Models;

use App\Enums\CourierStatus;
use App\Enums\VehicleType;
use Database\Factories\CourierProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property VehicleType $vehicle_type
 * @property string|null $plate
 * @property string $document_path Disco privado; nunca exposto pela API.
 * @property string $face_path Disco privado; nunca exposto pela API.
 * @property CourierStatus $status
 * @property string|null $rejection_reason
 * @property int|null $reviewed_by_id
 * @property \Illuminate\Support\Carbon|null $reviewed_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class CourierProfile extends Model
{
    /** @use HasFactory<CourierProfileFactory> */
    use HasFactory;

    /**
     * Sem $fillable aberto: quem cria a candidatura define cada campo.
     *
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @var list<string>
     */
    protected $hidden = ['document_path', 'face_path'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'vehicle_type' => VehicleType::class,
            'status' => CourierStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isApproved(): bool
    {
        return $this->status === CourierStatus::Approved;
    }
}
