<?php

use App\Enums\StatusConvenio;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('convenios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('empresa_id')->unique()->constrained('empresas_concedentes')->restrictOnDelete();
            $table->string('numero_processo', 80)->nullable()->unique();
            $table->date('data_inicio')->nullable();
            $table->date('data_vencimento')->nullable();
            $table->string('status', 30)->default(StatusConvenio::PENDENTE_ANALISE->value);
            $table->foreignId('homologado_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamp('homologado_em')->nullable();
            $table->timestamps();
            $table->index(['status', 'data_vencimento']);
        });

        Schema::create('documentos_empresa', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas_concedentes')->restrictOnDelete();
            $table->string('tipo', 32);
            $table->string('path')->unique();
            $table->string('mime', 40);
            $table->unsignedInteger('tamanho');
            $table->string('sha256', 64);
            $table->timestamps();
            $table->index(['empresa_id', 'tipo', 'sha256'], 'documentos_empresa_tipo_hash_index');
        });

        Schema::create('historicos_convenio', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('convenio_id')->constrained('convenios')->restrictOnDelete();
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->foreignId('documento_id')->nullable()->constrained('documentos_empresa')->restrictOnDelete();
            $table->string('acao', 30);
            $table->string('status_anterior', 30)->nullable();
            $table->string('status_novo', 30);
            $table->json('itens_pendencia')->nullable();
            $table->text('parecer')->nullable();
            $table->json('dados')->nullable();
            $table->timestamps();
        });

        // Dados legados não têm datas de homologação: não inferimos uma vigência.
        DB::table('empresas_concedentes')->select('id', 'status_convenio', 'created_at')->chunkById(200, function ($empresas): void {
            DB::table('convenios')->insert($empresas->map(fn ($empresa) => [
                'empresa_id' => $empresa->id,
                'status' => $empresa->status_convenio === StatusConvenio::ATIVO->value
                    ? StatusConvenio::PENDENTE_ANALISE->value : $empresa->status_convenio,
                'created_at' => $empresa->created_at ?? now(),
                'updated_at' => now(),
            ])->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historicos_convenio');
        Schema::dropIfExists('documentos_empresa');
        Schema::dropIfExists('convenios');
    }
};
