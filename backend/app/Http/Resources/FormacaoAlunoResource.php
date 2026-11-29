<?php

namespace App\Http\Resources;

use App\Models\Aluno;
use App\Models\User;

final class FormacaoAlunoResource
{
    public static function dados(User $usuario, ?Aluno $aluno): array
    {
        $turma = $aluno?->turma;

        return [
            'instituicao' => 'IFNMG – Campus Almenara',
            'matricula' => $aluno?->matricula ?? $usuario->matricula,
            'email' => $usuario->email,
            'curso' => $turma?->curso?->nome,
            'turma' => $turma?->nome,
            'turno' => $turma?->turno,
        ];
    }
}
