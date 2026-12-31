<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Http\ActivationController;
use App\Modules\Identity\Http\SessionController;
use Illuminate\Support\Facades\Route;

// Rutas de sesión, fuera de /api/v1 (docs/adr/0002). Sanctum añade /sanctum/csrf-cookie.
Route::prefix('auth')->group(function (): void {
    Route::post('login', [SessionController::class, 'login'])->middleware([...Access::public(), 'throttle:login']);
    Route::post('logout', [SessionController::class, 'logout'])->middleware(Access::user());
    Route::post('activate', ActivationController::class)->middleware([...Access::public(), 'throttle:activation']);
});
