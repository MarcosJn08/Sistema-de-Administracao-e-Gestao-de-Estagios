<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('vagas', fn (Blueprint $table) => $table->decimal('carga_horaria_semanal', 5, 2)->change());
    }

    public function down(): void
    {
        Schema::table('vagas', fn (Blueprint $table) => $table->unsignedTinyInteger('carga_horaria_semanal')->change());
    }
};
