<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentoGerado extends Model
{
    public const CERTIDAO = 'CERTIDAO_CONCLUSAO';

    public const TCE_MINUTA = 'TCE_MINUTA';

    public const TCE_HOMOLOGADO = 'TCE_HOMOLOGADO';

    protected $table = 'documentos_gerados';

    protected $fillable = ['estagio_id', 'tipo', 'versao', 'hash', 'sha256_pdf', 'dados'];

    protected $casts = ['dados' => 'array'];

    public function registro(): string
    {
        return sprintf('SAGE-%s-%06d', $this->created_at->format('Y'), $this->id);
    }

    public function caminho(): string
    {
        return "documentos_gerados/{$this->hash}.pdf";
    }
}
