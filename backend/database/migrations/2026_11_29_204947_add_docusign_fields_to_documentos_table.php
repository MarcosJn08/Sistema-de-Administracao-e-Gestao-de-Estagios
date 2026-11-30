<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('documentos', function (Blueprint $table) {
            $table->string('docusign_envelope_id', 100)->nullable()->index();
            $table->string('docusign_status', 50)->nullable(); // created, sent, delivered, completed, declined, voided
            $table->timestamp('docusign_enviado_em')->nullable();
            $table->timestamp('docusign_concluido_em')->nullable();
        });

        Schema::table('assinaturas_documento', function (Blueprint $table) {
            $table->string('docusign_recipient_id', 50)->nullable();
            $table->string('docusign_status', 50)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('documentos', function (Blueprint $table) {
            $table->dropColumn(['docusign_envelope_id', 'docusign_status', 'docusign_enviado_em', 'docusign_concluido_em']);
        });

        Schema::table('assinaturas_documento', function (Blueprint $table) {
            $table->dropColumn(['docusign_recipient_id', 'docusign_status']);
        });
    }
};
