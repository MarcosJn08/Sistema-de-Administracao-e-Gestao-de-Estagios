<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SolicitacaoOrientacao extends Model
{
    protected $table = 'solicitacoes_orientacao';

    protected $fillable = ['estagio_id', 'professor_orientador_id', 'status'];

    public function estagio()
    {
        return $this->belongsTo(Estagio::class);
    }

    public function orientador()
    {
        return $this->belongsTo(ProfessorOrientador::class, 'professor_orientador_id');
    }
}
