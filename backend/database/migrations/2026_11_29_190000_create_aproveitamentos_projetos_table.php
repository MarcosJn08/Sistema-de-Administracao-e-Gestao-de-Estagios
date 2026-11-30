<?php

use App\Enums\StatusAproveitamentoProjeto;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aproveitamentos_projetos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('estagio_id')->constrained('estagios')->cascadeOnDelete();
            $table->string('titulo');
            $table->string('tipo', 20);
            $table->decimal('horas_solicitadas', 4, 2);
            $table->string('certificado_path');
            $table->string('declaracao_horas_path');
            $table->string('status', 20)->default(StatusAproveitamentoProjeto::PENDENTE->value);
            $table->decimal('horas_homologadas', 4, 2)->default(0);
            $table->text('parecer')->nullable();
            $table->foreignId('analisado_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamp('analisado_em')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aproveitamentos_projetos');
    }
};
