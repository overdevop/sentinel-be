<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Modules\Identity\Models\User;
use Closure;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Termina una sesión al cumplir su duración máxima o si la cuenta se desactivó después de iniciarla (docs/adr/0002). */
final class LimitSessionDuration
{
    private const string STARTED_AT = 'session_started_at';

    private const string VERSION = 'session_version';

    public static function start(Session $session, User $user): void
    {
        $session->put(self::VERSION, $user->session_version);
        $session->put(self::STARTED_AT, now()->getTimestamp());
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession() && self::ended($request->session())) {
            // El usuario puede estar ya cargado: sin esto, esta solicitud seguiría autenticada.
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return $next($request);
    }

    private static function ended(Session $session): bool
    {
        if (! $session->has(Auth::guard('web')->getName())) {
            return false;
        }

        $user = Auth::guard('web')->user();

        if (! $user instanceof User || $session->get(self::VERSION) !== $user->session_version) {
            return true;
        }

        $startedAt = $session->get(self::STARTED_AT);

        // Una sesión autenticada sin fecha de inicio no es fiable.
        return ! is_int($startedAt)
            || now()->getTimestamp() - $startedAt >= config()->integer('session.max_lifetime') * 60;
    }
}
