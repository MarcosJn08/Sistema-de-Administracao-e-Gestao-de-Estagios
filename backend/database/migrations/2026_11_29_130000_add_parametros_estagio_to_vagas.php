<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vagas', function (Blueprint $table) {
            $table->foreignId('supervisor_empresa_id')->nullable()->constrained('supervisores_empresa')->nullOnDelete();
            $table->date('data_inicio_prevista')->nullable();
            $table->date('data_termino_prevista')->nullable();
            $table->decimal('carga_horaria_diaria', 4, 2)->nullable();
            $table->decimal('meta_horas_tce', 8, 2)->nullable();
            $table->string('modalidade_estagio', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('vagas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supervisor_empresa_id');
            $table->dropColumn(['data_inicio_prevista', 'data_termino_prevista', 'carga_horaria_diaria', 'meta_horas_tce', 'modalidade_estagio']);
        });
    }
};
