<?php

declare(strict_types=1);

namespace Database\Factories\Identity;

use App\Modules\Identity\Models\PlatformAdministrator;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Datos ficticios.
 *
 * @extends Factory<User>
 */
final class UserFactory extends Factory
{
    public const string PASSWORD = 'clave-ficticia-de-ejemplo';

    protected $model = User::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'status' => Status::Active,
        ];
    }

    /** Cuenta activada, con una contraseña ficticia. */
    public function withPassword(string $password = self::PASSWORD): static
    {
        return $this->state(['password' => $password]);
    }

    public function platformAdministrator(): static
    {
        return $this->afterCreating(function (User $user): void {
            (new PlatformAdministrator)->user()->associate($user)->save();
        });
    }

    public function inactive(): static
    {
        return $this->state(['status' => Status::Inactive]);
    }
}
