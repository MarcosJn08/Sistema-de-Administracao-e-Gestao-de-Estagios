<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DocumentoEmpresa extends Model
{
    use HasFactory;

    public const TIPOS_CADASTRO = [
        'contrato_social', 'certidao_receita', 'registro_profissional', 'comprovante_endereco', 'solicitacao_assinada', 'salubridade_assinada', 'anexo_direcao', 'solicitacao_direcao', 'salubridade_direcao',
    ];

    protected $table = 'documentos_empresa';

    protected $fillable = ['empresa_id', 'tipo', 'path', 'mime', 'tamanho', 'sha256'];

    protected $hidden = ['path', 'sha256'];

    public function nomeDownload(): string
    {
        $extensao = match ($this->mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => 'pdf',
        };

        return "{$this->tipo}-{$this->id}.{$extensao}";
    }
}
