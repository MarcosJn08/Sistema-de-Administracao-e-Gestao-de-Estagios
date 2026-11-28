<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vagas', function (Blueprint $table): void {
            $table->boolean('curriculo_obrigatorio')->default(false);
        });

        Schema::table('candidaturas', function (Blueprint $table): void {
            $table->string('curriculo_path')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('candidaturas')->whereNull('curriculo_path')->exists()) {
            throw new RuntimeException('Não é possível voltar a exigir currículo no banco enquanto houver candidaturas sem currículo.');
        }

        Schema::table('candidaturas', function (Blueprint $table): void {
            $table->string('curriculo_path')->nullable(false)->change();
        });

        Schema::table('vagas', fn (Blueprint $table) => $table->dropColumn('curriculo_obrigatorio'));
    }
};
