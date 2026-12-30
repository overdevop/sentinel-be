<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Database\Factories\Identity\OrganizationFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Límite de aislamiento de los datos (docs/adr/0003).
 *
 * @property string $id
 * @property string $name
 * @property Status $status
 */
#[UseFactory(OrganizationFactory::class)]
final class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory, HasUlids;

    protected $attributes = ['status' => Status::Active->value];

    protected $fillable = ['name'];

    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => Status::class];
    }
}
