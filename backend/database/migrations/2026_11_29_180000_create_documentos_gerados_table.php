<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('estagios', function (Blueprint $table) {
            $table->timestamp('homologado_em')->nullable();
            $table->foreignId('homologado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->decimal('horas_homologadas', 10, 2)->nullable();
        });

        Schema::create('documentos_gerados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('estagio_id')->constrained('estagios')->restrictOnDelete();
            $table->string('tipo', 32);
            $table->char('versao', 64);
            $table->char('hash', 64)->unique();
            $table->char('sha256_pdf', 64)->nullable();
            $table->json('dados');
            $table->timestamps();
            $table->unique(['estagio_id', 'tipo', 'versao']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documentos_gerados');
        Schema::table('estagios', function (Blueprint $table) {
            $table->dropConstrainedForeignId('homologado_por');
            $table->dropColumn(['homologado_em', 'horas_homologadas']);
        });
    }
};
