<?php

declare(strict_types=1);

namespace Database\Factories\Identity;

use App\Modules\Identity\Models\Organization;
use App\Modules\Identity\Models\Status;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Datos ficticios.
 *
 * @extends Factory<Organization>
 */
final class OrganizationFactory extends Factory
{
    protected $model = Organization::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => 'Organización Demo '.fake()->unique()->numberBetween(1, 99999),
            'status' => Status::Active,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['status' => Status::Inactive]);
    }
}
