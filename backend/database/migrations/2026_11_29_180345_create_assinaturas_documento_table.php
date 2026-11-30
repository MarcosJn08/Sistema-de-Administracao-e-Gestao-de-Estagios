<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('assinaturas_documento', function (Blueprint $table) {
            $table->id();
            $table->foreignId('documento_id')->constrained('documentos')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('usuarios')->cascadeOnDelete();
            $table->string('tipo_parte', 20); // aluno, empresa, ifnmg
            $table->string('hash_sha256', 64);
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('assinado_em');
            $table->timestamps();

            $table->unique(['documento_id', 'tipo_parte']);
            $table->index(['hash_sha256']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assinaturas_documento');
    }
};
