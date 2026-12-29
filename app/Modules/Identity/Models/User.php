<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Database\Factories\Identity\UserFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Persona con acceso a la plataforma. Su estado es global: no depende de ninguna organización.
 *
 * @property string $id
 * @property string $name
 * @property string $email
 * @property Status $status
 */
#[UseFactory(UserFactory::class)]
final class User extends Model
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUlids;

    protected $attributes = ['status' => Status::Active->value];

    protected $fillable = ['name', 'email'];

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

    /**
     * Se guarda sin espacios y en minúsculas, para que una persona no tenga dos cuentas.
     *
     * @return Attribute<string, string>
     */
    protected function email(): Attribute
    {
        return Attribute::set(fn (string $value): string => Str::lower(trim($value)));
    }
}
