<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('perfis_aluno', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('usuario_id')->unique()->constrained('usuarios')->cascadeOnDelete();
            $table->string('telefone', 25)->nullable();
            $table->longText('foto')->nullable();
            $table->string('endereco', 300)->nullable();
            $table->string('cep', 9)->nullable();
            $table->text('resumo')->nullable();
            $table->json('habilidades')->nullable();
            $table->text('experiencia')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('perfis_aluno');
    }
};
