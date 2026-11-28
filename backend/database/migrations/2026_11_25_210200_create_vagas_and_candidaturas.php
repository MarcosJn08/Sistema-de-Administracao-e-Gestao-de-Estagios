<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vagas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas_concedentes')->restrictOnDelete();
            $table->foreignId('curso_id')->constrained('cursos')->restrictOnDelete();
            $table->string('titulo', 160);
            $table->string('area', 100);
            $table->string('modalidade', 20);
            $table->string('tipo_estagio', 20);
            $table->string('localizacao', 120);
            $table->decimal('bolsa', 10, 2)->nullable();
            $table->unsignedTinyInteger('carga_horaria_semanal');
            $table->string('horario', 120)->nullable();
            $table->unsignedSmallInteger('quantidade');
            $table->text('descricao');
            $table->json('requisitos');
            $table->json('beneficios');
            $table->string('status', 16)->default('rascunho');
            $table->timestamp('data_publicacao')->nullable();
            $table->timestamps();
            $table->index(['empresa_id', 'status']);
        });

        Schema::create('candidaturas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vaga_id')->constrained('vagas')->restrictOnDelete();
            $table->foreignId('aluno_id')->constrained('alunos')->restrictOnDelete();
            $table->string('status', 16)->default('em_analise');
            $table->text('carta_apresentacao');
            $table->string('curriculo_path');
            $table->timestamp('data_candidatura');
            $table->timestamps();
            $table->unique(['vaga_id', 'aluno_id']);
            $table->index(['vaga_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidaturas');
        Schema::dropIfExists('vagas');
    }
};
