<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Database\Factories\Identity\UserFactory;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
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
 * @property string|null $password Hash. Es null hasta que se activa la cuenta.
 * @property int $session_version Una sesión solo es válida si se inició con la versión actual.
 */
#[UseFactory(UserFactory::class)]
final class User extends Model implements AuthenticatableContract
{
    /** @use HasFactory<UserFactory> */
    use Authenticatable, HasFactory, HasUlids;

    protected $attributes = ['status' => Status::Active->value, 'session_version' => 0];

    protected $fillable = ['name', 'email'];

    protected $hidden = ['password', 'session_version'];

    protected static function booted(): void
    {
        // Sin esto, una sesión anterior volvería a funcionar al reactivar la cuenta.
        self::updating(function (self $user): void {
            if ($user->isDirty('status') && $user->status === Status::Inactive) {
                $user->session_version++;
            }
        });
    }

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

    public function isPlatformAdministrator(): bool
    {
        return PlatformAdministrator::query()->whereKey($this->id)->exists();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => Status::class, 'password' => 'hashed', 'session_version' => 'integer'];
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
