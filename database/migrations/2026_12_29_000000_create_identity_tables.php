<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Usuarios, organizaciones y membresías, con estados independientes (docs/adr/0004).
 * Las claves foráneas impiden eliminar un usuario o una organización con historia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('name', 120);
            $email = $table->string('email', 254)->unique();
            $table->enum('status', ['active', 'inactive']);
            $table->timestamps(6);

            // La intercalación general considera iguales "jose" y "josé": confundiría dos cuentas distintas.
            if (DB::getDriverName() === 'mariadb') {
                $email->collation('utf8mb4_bin');
            }
        });

        Schema::create('organizations', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('name', 120);
            $table->enum('status', ['active', 'inactive']);
            $table->timestamps(6);
        });

        Schema::create('memberships', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('user_id')->constrained()->restrictOnDelete();
            $table->enum('status', ['active', 'inactive']);
            $table->timestamps(6);

            $table->unique(['organization_id', 'user_id']);
            // Destino de las claves foráneas compuestas que impiden cruces entre organizaciones (docs/adr/0003).
            $table->unique(['organization_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memberships');
        Schema::dropIfExists('organizations');
        Schema::dropIfExists('users');
    }
};
