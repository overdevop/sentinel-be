<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Enlaces de un solo uso para definir la contraseña (docs/adr/0004). La versión de sesión y la fecha de activación quedan
 * a cargo de la base de datos, para que se cumplan también con consultas masivas y lecturas antiguas.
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
            // Versión de la cuenta al emitirlo: cualquier cambio posterior de estado o de contraseña lo invalida.
            $table->unsignedInteger('session_version');
        });

        // Primera activación. Distingue un alta pendiente de una recuperación, que también deja la cuenta sin contraseña.
        Schema::table('users', function (Blueprint $table): void {
            $table->dateTime('activated_at')->nullable();
        });
        // Hasta ahora, una contraseña solo se definía al crear la cuenta.
        DB::table('users')->whereNotNull('password')->update(['activated_at' => DB::raw('created_at')]);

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

        // La fecha se registra una vez y no se puede retirar ni cambiar.
        foreach (DB::getDriverName() === 'mariadb' ? [
            'CREATE TRIGGER users_activated_on_insert BEFORE INSERT ON users FOR EACH ROW
                SET NEW.activated_at = IF(NEW.password IS NULL, NULL, UTC_TIMESTAMP())',
            'CREATE TRIGGER users_activated_on_update BEFORE UPDATE ON users FOR EACH ROW
                SET NEW.activated_at = COALESCE(OLD.activated_at, IF(NEW.password IS NULL, NULL, UTC_TIMESTAMP()))',
        ] : [
            "CREATE TRIGGER users_activated_on_insert AFTER INSERT ON users FOR EACH ROW
                BEGIN
                    UPDATE users SET activated_at = CASE WHEN NEW.password IS NOT NULL THEN datetime('now') END WHERE id = NEW.id;
                END",
            "CREATE TRIGGER users_activated_on_update AFTER UPDATE OF password, activated_at ON users FOR EACH ROW
                BEGIN
                    UPDATE users SET activated_at = COALESCE(OLD.activated_at, CASE WHEN NEW.password IS NOT NULL THEN datetime('now') END)
                    WHERE id = NEW.id;
                END",
        ] as $trigger) {
            DB::unprepared($trigger);
        }
    }

    public function down(): void
    {
        foreach (['users_end_sessions', 'users_activated_on_insert', 'users_activated_on_update'] as $trigger) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}");
        }

        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('activated_at'));
        Schema::dropIfExists('activation_tokens');
    }
};
