<?php

namespace App\Models;

use App\Enums\StatusAproveitamentoProjeto;
use App\Enums\TipoProjeto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AproveitamentoProjeto extends Model
{
    public const LIMITE_HORAS = 40;

    protected $table = 'aproveitamentos_projetos';

    protected $fillable = [
        'titulo', 'tipo', 'horas_solicitadas', 'certificado_path', 'declaracao_horas_path',
        'status', 'horas_homologadas', 'parecer', 'analisado_por', 'analisado_em',
    ];

    protected $attributes = [
        'status' => StatusAproveitamentoProjeto::PENDENTE->value,
        'horas_homologadas' => 0,
    ];

    protected $hidden = ['certificado_path', 'declaracao_horas_path'];

    protected $casts = [
        'tipo' => TipoProjeto::class,
        'status' => StatusAproveitamentoProjeto::class,
        'horas_solicitadas' => 'float',
        'horas_homologadas' => 'float',
        'analisado_em' => 'datetime',
    ];

    public function estagio(): BelongsTo
    {
        return $this->belongsTo(Estagio::class);
    }
}
