<?php

namespace Database\Factories;

use App\Models\DocumentoEmpresa;
use App\Models\EmpresaConcedente;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<DocumentoEmpresa> */
class DocumentoEmpresaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'empresa_id' => EmpresaConcedente::factory(),
            'tipo' => 'contrato_social',
            'path' => 'documentos_empresa/'.Str::uuid().'.pdf',
            'mime' => 'application/pdf',
            'tamanho' => 1024,
            'sha256' => hash('sha256', Str::uuid()->toString()),
        ];
    }
}
