<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Enlaces de un solo uso para definir la contraseña (docs/adr/0004), y versión de sesión a cargo de la base de datos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activation_tokens', function (Blueprint $table): void {
            // Una fila por cuenta: emitir un enlace nuevo reemplaza el anterior.
            $table->foreignUlid('user_id')->primary()->constrained()->restrictOnDelete();
            // SHA-256 del token, que tiene 256 bits aleatorios. El token no se guarda.
            $table->char('token_hash', 64)->unique();
            $table->dateTime('expires_at', 6);
        });

        // Todo cambio de estado o de contraseña termina las sesiones anteriores, también si varios coinciden, si parten
        // de una lectura antigua o si se hacen con una consulta masiva. La aplicación no puede asignar esta versión.
        DB::unprepared(DB::getDriverName() === 'mariadb'
            ? 'CREATE TRIGGER users_end_sessions BEFORE UPDATE ON users FOR EACH ROW
                SET NEW.session_version = OLD.session_version
                    + IF(NEW.status <=> OLD.status AND BINARY NEW.password <=> BINARY OLD.password, 0, 1)'
            : 'CREATE TRIGGER users_end_sessions AFTER UPDATE OF status, password, session_version ON users FOR EACH ROW
                BEGIN
                    UPDATE users SET session_version = OLD.session_version
                        + (NEW.status IS NOT OLD.status OR NEW.password IS NOT OLD.password)
                    WHERE id = NEW.id;
                END');
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS users_end_sessions');
        Schema::dropIfExists('activation_tokens');
    }
};
