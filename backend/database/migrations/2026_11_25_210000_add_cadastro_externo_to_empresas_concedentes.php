<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empresas_concedentes', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->unique()->constrained('usuarios')->nullOnDelete();
            $table->string('tipo', 10)->default('juridica');
            $table->string('nome_fantasia')->nullable();
            $table->string('ramo_atividade')->nullable();
            $table->string('cpf_representante', 11)->nullable();
            $table->string('telefone', 11)->nullable();
            $table->string('cidade', 100)->nullable();
            $table->string('estado', 2)->nullable();
            $table->string('cep', 8)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('empresas_concedentes', function (Blueprint $table): void {
            $table->dropForeign(['user_id']);
            $table->dropUnique(['user_id']);
            $table->dropColumn(['user_id', 'tipo', 'nome_fantasia', 'ramo_atividade', 'cpf_representante', 'telefone', 'cidade', 'estado', 'cep']);
        });
    }
};
