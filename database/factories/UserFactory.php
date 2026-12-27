<?php

namespace Database\Factories;

use App\Domain\Auth\Enums\UserStatus;
use App\Domain\Auth\Models\User;
use App\Domain\Auth\Services\PhoneNormalizer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $phone = '+201'.fake()->unique()->numerify('#########');

        return [
            'phone' => $phone,
            'phone_hash' => PhoneNormalizer::hash($phone),
            'phone_verified_at' => now(),
            'name' => fake()->name(),
            'status' => UserStatus::Active,
            'push_enabled' => true,
        ];
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => UserStatus::Suspended,
        ]);
    }
}
