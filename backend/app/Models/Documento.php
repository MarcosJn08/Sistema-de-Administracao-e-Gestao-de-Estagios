<?php

namespace App\Models;

use App\Enums\StatusDocumento;
use App\Enums\TipoDocumento;
use Illuminate\Database\Eloquent\Model;

class Documento extends Model
{
    protected $hidden = ['arquivo_path', 'arquivo_direcao_path', 'arquivo_orientador_path'];

    protected $table = 'documentos';

    protected $fillable = [
        'estagio_id',
        'aluno_id',
        'tipo',
        'status',
        'observacoes',
        'docusign_envelope_id',
        'docusign_status',
        'docusign_enviado_em',
        'docusign_concluido_em',
    ];

    protected $casts = [
        'secretaria' => 'array',
        'tipo' => TipoDocumento::class,
        'status' => StatusDocumento::class,
        'docusign_enviado_em' => 'datetime',
        'docusign_concluido_em' => 'datetime',
        'prazo_reenvio' => 'date',
    ];

    public function estagio()
    {
        return $this->belongsTo(Estagio::class);
    }

    public function aluno()
    {
        return $this->belongsTo(Aluno::class);
    }

    public function assinaturas()
    {
        return $this->hasMany(AssinaturaDocumento::class);
    }
}
