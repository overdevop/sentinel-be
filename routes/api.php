<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Http\MeController;
use Illuminate\Support\Facades\Route;

// Rutas de la API v1. El prefijo /api/v1 se define en bootstrap/app.php.
Route::get('me', MeController::class)->middleware(Access::user());
