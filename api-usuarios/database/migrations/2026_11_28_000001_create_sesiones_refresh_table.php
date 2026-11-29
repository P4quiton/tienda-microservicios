<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sesiones_refresh', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('familia_id')->index();

            $table->foreignUuid('usuario_id')
                ->constrained('usuarios')
                ->cascadeOnDelete();

            $table->string('token_hash', 64)->unique();

            $table->timestampTz('expira_en')->index();

            $table->timestampTz('usado_en')->nullable();

            $table->timestampTz('revocado_en')->nullable();

            $table->timestampTz('creado_en');

            $table->index(['usuario_id', 'revocado_en']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sesiones_refresh');
    }
};
