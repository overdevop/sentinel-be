<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table): void {
            // Si se omite, se aplica el rol con menos permisos.
            $table->enum('role', ['organization_admin', 'tech_lead', 'developer', 'observer'])->default('observer');
        });

        Schema::create('platform_administrators', function (Blueprint $table): void {
            $table->foreignUlid('user_id')->primary()->constrained()->restrictOnDelete();
            $table->timestamps(6);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_administrators');

        Schema::table('memberships', function (Blueprint $table): void {
            $table->dropColumn('role');
        });
    }
};
