<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Auditoría de solo añadir. Dos triggers rechazan cualquier cambio, también desde una consulta directa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_entries', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            // Es null en las acciones de plataforma y de sesión.
            $table->foreignUlid('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->enum('actor_type', ['user', 'anonymous', 'console', 'system']);
            $table->foreignUlid('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('action', 61);
            $table->string('entity_type', 30);
            $table->ulid('entity_id')->nullable();
            $table->json('metadata');
            $table->ulid('correlation_id')->index();
            $table->dateTime('occurred_at', 6);

            $table->index(['organization_id', 'occurred_at']);
        });

        foreach (['UPDATE', 'DELETE'] as $operation) {
            $reject = DB::getDriverName() === 'mariadb'
                ? "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_entries is append-only'"
                : "BEGIN SELECT RAISE(ABORT, 'audit_entries is append-only'); END";

            DB::unprepared('CREATE TRIGGER audit_entries_reject_'.strtolower($operation)." BEFORE {$operation} ON audit_entries FOR EACH ROW {$reject}");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_entries');
    }
};
