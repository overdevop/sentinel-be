<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Enlace pendiente para definir la contraseña de una cuenta. Solo se usa desde ActivationTokens.
 *
 * @property string $user_id
 * @property string $token_hash
 * @property CarbonImmutable $expires_at
 */
final class ActivationToken extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'user_id';

    protected $keyType = 'string';

    protected $fillable = [];

    protected $hidden = ['token_hash'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime'];
    }
}
