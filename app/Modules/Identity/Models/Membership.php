<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Database\Factories\Identity\MembershipFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Acceso de un usuario a una organización. Se desactiva en lugar de eliminarse, para conservar la historia.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $user_id
 * @property Status $status
 * @property Role $role
 * @property-read User $user
 * @property-read Organization $organization
 */
#[UseFactory(MembershipFactory::class)]
final class Membership extends Model
{
    /** @use HasFactory<MembershipFactory> */
    use HasFactory, HasUlids;

    protected $attributes = ['status' => Status::Active->value, 'role' => Role::Observer->value];

    // La organización, el usuario y el rol se asignan de forma explícita, nunca desde los datos de una solicitud.
    protected $fillable = [];

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => Status::class, 'role' => Role::class];
    }
}
