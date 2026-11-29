<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('solicitacoes_orientacao', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('estagio_id')->constrained('estagios')->cascadeOnDelete();
            $table->foreignId('professor_orientador_id')->constrained('professores_orientadores')->restrictOnDelete();
            $table->string('status', 16)->default('PENDENTE');
            $table->timestamps();
            $table->index(['professor_orientador_id', 'status']);
            $table->index(['estagio_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitacoes_orientacao');
    }
};
