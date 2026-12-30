<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // Es null hasta que la persona activa su cuenta y define su contraseña (docs/adr/0004).
            $table->string('password')->nullable();
            // Cambia al desactivar la cuenta: las sesiones iniciadas antes dejan de ser válidas (docs/adr/0002).
            $table->unsignedInteger('session_version')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['password', 'session_version']);
        });
    }
};
