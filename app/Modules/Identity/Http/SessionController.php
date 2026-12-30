<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Http\Errors\ApiException;
use App\Http\Errors\ErrorCode;
use App\Modules\Identity\Actions\VerifyCredentials;
use App\Modules\Identity\Contracts\AuditAction;
use App\Modules\Identity\Contracts\AuditActor;
use App\Modules\Identity\Contracts\AuditEvent;
use App\Modules\Identity\Contracts\AuditTrail;
use App\Modules\Identity\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

final class SessionController
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function login(LoginRequest $request, VerifyCredentials $verify): Response
    {
        $email = $request->string('email')->value();
        $user = $verify($email, $request->string('password')->value());

        if ($user === null) {
            // No se guarda el correo recibido: alguien puede escribir ahí su contraseña por error.
            $id = User::query()->where('email', User::normalizeEmail($email))->first(['id'])?->id;
            $this->audit->record(new AuditEvent(AuditActor::anonymous(), AuditAction::SessionLoginFailed, null, $id));

            throw new ApiException(ErrorCode::InvalidCredentials);
        }

        // Antes de abrir la sesión: si no se puede auditar, no se inicia.
        $this->audit->record(new AuditEvent(AuditActor::user($user->id), AuditAction::SessionStarted, null, $user->id));

        // Descarta los datos de una sesión anterior, que podría ser de otra persona. El login cambia el identificador.
        $request->session()->invalidate();
        LimitSessionDuration::start($request->session(), $user);
        Auth::guard('web')->login($user);

        return response()->noContent();
    }

    public function logout(#[CurrentUser] User $user, Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // La sesión ya está cerrada. Un error haría creer que sigue abierta, así que el fallo se registra y no se responde.
        try {
            $this->audit->record(new AuditEvent(AuditActor::user($user->id), AuditAction::SessionEnded, null, $user->id));
        } catch (Throwable $exception) {
            report($exception);
            Log::critical('No se pudo auditar el cierre de una sesión', ['userId' => $user->id]);
        }

        return response()->noContent();
    }
}
