<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('empresas_concedentes', function (Blueprint $table): void {
            $table->json('dados_documentais')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('empresas_concedentes', function (Blueprint $table): void {
            $table->dropColumn('dados_documentais');
        });
    }
};
