<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Http\Errors\ApiException;
use App\Http\Errors\ErrorCode;
use App\Modules\Identity\Actions\VerifyCredentials;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

final class SessionController
{
    public function login(LoginRequest $request, VerifyCredentials $verify): Response
    {
        $user = $verify($request->string('email')->value(), $request->string('password')->value())
            ?? throw new ApiException(ErrorCode::InvalidCredentials);

        // Descarta los datos de una sesión anterior, que podría ser de otra persona. El login cambia el identificador.
        $request->session()->invalidate();
        LimitSessionDuration::start($request->session(), $user);
        Auth::guard('web')->login($user);

        return response()->noContent();
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
