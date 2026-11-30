<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('diarios_frequencia', function (Blueprint $table) {
            $table->time('segunda_entrada')->nullable();
            $table->time('segunda_saida')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('diarios_frequencia', fn (Blueprint $table) => $table->dropColumn(['segunda_entrada', 'segunda_saida']));
    }
};
