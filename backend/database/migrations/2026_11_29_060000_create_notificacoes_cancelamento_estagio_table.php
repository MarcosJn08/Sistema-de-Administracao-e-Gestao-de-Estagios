<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notificacoes_cancelamento_estagio', function (Blueprint $table): void {
            $table->foreignId('estagio_id')->primary()->constrained('estagios')->cascadeOnDelete();
            $table->timestamp('criado_em');
            $table->timestamp('processado_em')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notificacoes_cancelamento_estagio');
    }
};
