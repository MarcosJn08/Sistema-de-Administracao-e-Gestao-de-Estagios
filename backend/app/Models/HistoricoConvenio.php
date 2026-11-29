<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HistoricoConvenio extends Model
{
    use HasFactory;

    protected $table = 'historicos_convenio';

    protected $fillable = ['usuario_id', 'documento_id', 'acao', 'status_anterior', 'status_novo', 'itens_pendencia', 'parecer', 'dados'];

    protected $casts = ['itens_pendencia' => 'array', 'dados' => 'array'];

    public function convenio(): BelongsTo
    {
        return $this->belongsTo(Convenio::class);
    }
}
