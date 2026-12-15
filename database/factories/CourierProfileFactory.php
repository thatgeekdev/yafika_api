<?php

namespace Database\Factories;

use App\Enums\CourierStatus;
use App\Enums\VehicleType;
use App\Models\CourierProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourierProfile>
 */
class CourierProfileFactory extends Factory
{
    protected $model = CourierProfile::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'vehicle_type' => VehicleType::Motorcycle->value,
            'plate' => 'ABC 123 MC',
            'document_path' => 'courier-documents/0/document.jpg',
            'face_path' => 'courier-documents/0/face.jpg',
            'status' => CourierStatus::Pending->value,
        ];
    }

    public function approved(?User $reviewer = null): static
    {
        return $this->state(fn () => [
            'status' => CourierStatus::Approved->value,
            'reviewed_by_id' => $reviewer?->id,
            'reviewed_at' => now(),
        ]);
    }

    public function rejected(string $reason = 'Documento ilegível.'): static
    {
        return $this->state(fn () => [
            'status' => CourierStatus::Rejected->value,
            'rejection_reason' => $reason,
            'reviewed_at' => now(),
        ]);
    }

    public function bicycle(): static
    {
        return $this->state(fn () => [
            'vehicle_type' => VehicleType::Bicycle->value,
            'plate' => null,
        ]);
    }
}
