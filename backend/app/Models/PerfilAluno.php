<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PerfilAluno extends Model
{
    protected $table = 'perfis_aluno';

    protected $fillable = ['telefone', 'foto', 'endereco', 'cep', 'resumo', 'habilidades', 'experiencia'];

    protected $hidden = ['foto', 'telefone', 'endereco', 'cep'];

    protected $casts = ['habilidades' => 'array'];
}
