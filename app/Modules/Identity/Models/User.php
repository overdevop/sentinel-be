<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Carbon\CarbonImmutable;
use Database\Factories\Identity\UserFactory;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * Persona con acceso a la plataforma. Su estado es global: no depende de ninguna organización.
 *
 * @property string $id
 * @property string $name
 * @property string $email
 * @property Status $status
 * @property string|null $password Hash. Es null hasta que se activa la cuenta, y durante una recuperación.
 * @property CarbonImmutable|null $activated_at Primera activación. La asigna la base de datos y ya no cambia.
 * @property CarbonImmutable $created_at
 * @property-read PlatformAdministrator|null $platformAdministrator
 * @property int $session_version Una sesión solo es válida si se inició con la versión actual. La base de datos la aumenta al cambiar el estado o la contraseña.
 */
#[UseFactory(UserFactory::class)]
final class User extends Model implements AuthenticatableContract
{
    /** @use HasFactory<UserFactory> */
    use Authenticatable, HasFactory, HasUlids;

    protected $attributes = ['status' => Status::Active->value, 'session_version' => 0];

    protected $fillable = ['name', 'email'];

    protected $hidden = ['password', 'session_version'];

    /** Sin columna: no existe la opción "recordarme" (docs/adr/0002). */
    public function getRememberTokenName(): string
    {
        return '';
    }

    public static function normalizeEmail(string $email): string
    {
        return Str::lower(trim($email));
    }

    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** @return HasOne<PlatformAdministrator, $this> */
    public function platformAdministrator(): HasOne
    {
        return $this->hasOne(PlatformAdministrator::class);
    }

    public function isPlatformAdministrator(): bool
    {
        return PlatformAdministrator::query()->whereKey($this->id)->exists();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => Status::class, 'password' => 'hashed', 'session_version' => 'integer', 'activated_at' => 'immutable_datetime'];
    }

    /**
     * Se guarda sin espacios y en minúsculas, para que una persona no tenga dos cuentas.
     *
     * @return Attribute<string, string>
     */
    protected function email(): Attribute
    {
        return Attribute::set(self::normalizeEmail(...));
    }
}
