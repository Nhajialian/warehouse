<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'is_active' => true,
            // نقش پیش‌فرض: اپراتور انبار (اگر وجود نداشت ساخته می‌شود)
            'role_id' => fn () => Role::firstOrCreate(
                ['name' => 'warehouse_operator'],
                ['title' => 'اپراتور انبار']
            )->id,
        ];
    }

    // استفاده: User::factory()->withRole('warehouse_manager')->create()
    public function withRole(string $roleName): static
    {
        return $this->state(fn (array $attributes) => [
            'role_id' => Role::where('name', $roleName)->firstOrFail()->id,
        ]);
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}