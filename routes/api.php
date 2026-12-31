<?php

declare(strict_types=1);

use App\Http\Responses\ApiResponse;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Http\MeController;
use App\Modules\Identity\Http\PlatformUserController;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

// Rutas de la API v1. El prefijo /api/v1 se define en bootstrap/app.php.

// Solo indica que la API está viva: no abre sesión ni usa MariaDB o Redis. El proxy limita sus solicitudes.
Route::get('health', fn () => ApiResponse::item(['status' => 'ok']))
    ->middleware(Access::public())
    ->withoutMiddleware(EnsureFrontendRequestsAreStateful::class);

Route::get('me', MeController::class)->middleware(Access::user());

// Administración de la plataforma. No da acceso a los datos de las organizaciones (docs/adr/0004).
Route::prefix('platform')->middleware(Access::platformAdministrator())->group(function (): void {
    Route::get('users', [PlatformUserController::class, 'index']);
    Route::post('users', [PlatformUserController::class, 'store']);
    Route::get('users/{userId}', [PlatformUserController::class, 'show']);
    Route::patch('users/{userId}', [PlatformUserController::class, 'update']);
    Route::post('users/{userId}/activation-link', [PlatformUserController::class, 'createActivationLink']);
});
