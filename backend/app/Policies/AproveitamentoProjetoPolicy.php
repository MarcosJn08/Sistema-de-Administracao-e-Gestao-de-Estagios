<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Aluno;
use App\Models\Estagio;
use App\Models\User;

class AproveitamentoProjetoPolicy
{
    public function create(User $usuario, Estagio $estagio): bool
    {
        return $this->pertenceAoAluno($usuario, $estagio->aluno);
    }

    public function view(User $usuario, Aluno $aluno): bool
    {
        return $this->analisar($usuario) || $this->pertenceAoAluno($usuario, $aluno);
    }

    public function analisar(User $usuario): bool
    {
        return $usuario->temPerfil(UserRole::DIRETOR);
    }

    private function pertenceAoAluno(User $usuario, Aluno $aluno): bool
    {
        return $usuario->temPerfil(UserRole::ALUNO) && $aluno->usuario_id === $usuario->id;
    }
}
