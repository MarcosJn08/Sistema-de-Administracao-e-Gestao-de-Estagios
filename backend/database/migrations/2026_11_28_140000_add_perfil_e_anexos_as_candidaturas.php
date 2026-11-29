<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidaturas', function (Blueprint $table): void {
            $table->json('habilidades')->nullable();
            $table->text('resumo')->nullable();
            $table->text('experiencia')->nullable();
        });

        Schema::create('anexos_candidatura', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('candidatura_id')->constrained('candidaturas')->restrictOnDelete();
            $table->string('nome');
            $table->string('path')->unique();
            $table->string('mime', 40);
            $table->unsignedInteger('tamanho');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anexos_candidatura');
        Schema::table('candidaturas', fn (Blueprint $table) => $table->dropColumn(['habilidades', 'resumo', 'experiencia']));
    }
};
