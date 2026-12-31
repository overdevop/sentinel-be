<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Http\Errors\ApiException;
use App\Http\Errors\ErrorCode;
use App\Modules\Identity\Actions\ActivateAccount;
use Illuminate\Http\Response;

final class ActivationController
{
    /** No inicia sesión: la persona entra después con su contraseña. */
    public function __invoke(ActivateRequest $request, ActivateAccount $activate): Response
    {
        if (! $activate($request->string('token')->value(), $request->string('password')->value())) {
            throw new ApiException(ErrorCode::ActivationTokenInvalid);
        }

        return response()->noContent();
    }
}
