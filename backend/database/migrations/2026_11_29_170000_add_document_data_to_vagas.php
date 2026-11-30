<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('vagas', function (Blueprint $table) {
            $table->text('atividades_principais')->nullable();
            $table->string('numero_apolice')->nullable();
            $table->string('nome_seguradora')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('vagas', fn (Blueprint $table) => $table->dropColumn(['atividades_principais', 'numero_apolice', 'nome_seguradora']));
    }
};
