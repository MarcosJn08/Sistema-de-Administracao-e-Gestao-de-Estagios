<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('estagios', function (Blueprint $table) {
            $table->foreignId('candidatura_id')->nullable()->unique()->constrained('candidaturas')->restrictOnDelete();
            $table->foreignId('supervisor_empresa_id')->nullable()->change();
            $table->string('modalidade', 30)->nullable()->change();
            $table->date('data_inicio')->nullable()->change();
            $table->date('data_termino')->nullable()->change();
            $table->decimal('carga_horaria_diaria', 4, 2)->nullable()->change();
        });

        DB::table('candidaturas')->join('vagas', 'vagas.id', '=', 'candidaturas.vaga_id')
            ->where('candidaturas.status', 'aprovado')
            ->select('candidaturas.id as candidatura_id', 'candidaturas.aluno_id', 'vagas.empresa_id',
                'vagas.curso_id', 'vagas.titulo', 'vagas.carga_horaria_semanal', 'vagas.bolsa')
            ->orderBy('candidaturas.id')->chunk(100, function ($candidaturas) {
                foreach ($candidaturas as $candidatura) {
                    DB::table('estagios')->insertOrIgnore([
                        'candidatura_id' => $candidatura->candidatura_id,
                        'aluno_id' => $candidatura->aluno_id,
                        'empresa_concedente_id' => $candidatura->empresa_id,
                        'curso_id' => $candidatura->curso_id,
                        'cargo' => $candidatura->titulo,
                        'carga_horaria_semanal' => $candidatura->carga_horaria_semanal,
                        'bolsa_auxilio' => $candidatura->bolsa,
                        'status' => 'RASCUNHO',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        if (DB::table('estagios')->whereNull('supervisor_empresa_id')->orWhereNull('modalidade')
            ->orWhereNull('data_inicio')->orWhereNull('data_termino')->orWhereNull('carga_horaria_diaria')->exists()) {
            throw new RuntimeException('Complete os rascunhos antes de reverter esta migração.');
        }
        Schema::table('estagios', function (Blueprint $table) {
            $table->dropConstrainedForeignId('candidatura_id');
            $table->foreignId('supervisor_empresa_id')->nullable(false)->change();
            $table->string('modalidade', 30)->nullable(false)->change();
            $table->date('data_inicio')->nullable(false)->change();
            $table->date('data_termino')->nullable(false)->change();
            $table->decimal('carga_horaria_diaria', 4, 2)->nullable(false)->change();
        });
    }
};
