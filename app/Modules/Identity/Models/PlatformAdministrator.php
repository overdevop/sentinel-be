<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Condición de administrador de plataforma. Está separada de las membresías y no da acceso a sus datos (docs/adr/0004).
 *
 * @property string $user_id
 */
final class PlatformAdministrator extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'user_id';

    protected $keyType = 'string';

    // Se asigna con su relación, nunca desde los datos de una solicitud.
    protected $fillable = [];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
