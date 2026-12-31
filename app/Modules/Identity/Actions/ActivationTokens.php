<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\ActivationToken;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Tokens de un solo uso (docs/adr/0004). La base solo guarda su hash.
 *
 * Quien los emite o los usa debe tener bloqueada la cuenta en una transacción.
 */
final class ActivationTokens
{
    /** Invalida el enlace anterior de la cuenta. */
    public function issue(User $user, int $minutes): ActivationLink
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $expiresAt = now()->addMinutes($minutes)->toImmutable();

        $record = ActivationToken::query()->find($user->id) ?? new ActivationToken;
        $record->user_id = $user->id;
        $record->token_hash = self::hash($token);
        $record->expires_at = $expiresAt;
        $record->save();

        // El navegador no envía el fragmento al servidor, así que no queda en los registros de acceso.
        return new ActivationLink(rtrim(config()->string('app.url'), '/').'/activar#token='.$token, $expiresAt);
    }

    /** Cuenta a la que pertenece un token vigente. Solo es una consulta: consume() decide. */
    public function owner(#[\SensitiveParameter] string $token): ?string
    {
        return $this->valid($token)->first(['user_id'])?->user_id;
    }

    /** Gasta el token. Devuelve false si ya se usó, venció o fue reemplazado. */
    public function consume(User $user, #[\SensitiveParameter] string $token): bool
    {
        return $this->valid($token)->whereKey($user->id)->delete() === 1;
    }

    public function revoke(User $user): void
    {
        ActivationToken::query()->whereKey($user->id)->delete();
    }

    /** @return Builder<ActivationToken> */
    private function valid(#[\SensitiveParameter] string $token): Builder
    {
        return ActivationToken::query()
            ->where('token_hash', self::hash($token))
            // Laravel omitiría los microsegundos, y el enlace serviría hasta un segundo de más.
            ->where('expires_at', '>', now()->format('Y-m-d H:i:s.u'));
    }

    private static function hash(#[\SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }
}
