<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Estagio;
use App\Models\User;

class EstagioPolicy
{
    public function viewAny(User $usuario): bool
    {
        return true;
    }

    public function create(User $usuario): bool
    {
        return $usuario->temPerfil(UserRole::DIRETOR, UserRole::EMPRESA);
    }

    public function update(User $usuario, Estagio $estagio): bool
    {
        return $usuario->temPerfil(UserRole::DIRETOR)
            || ($estagio->status === \App\Enums\StatusEstagio::RASCUNHO
                && $usuario->temPerfil(UserRole::EMPRESA) && $estagio->empresa?->user_id === $usuario->id);
    }

    public function view(User $usuario, Estagio $estagio): bool
    {
        return $usuario->temPerfil(UserRole::DIRETOR)
            || ($usuario->temPerfil(UserRole::ALUNO) && $estagio->aluno->usuario_id === $usuario->id)
            || ($usuario->temPerfil(UserRole::PROFESSOR) && $estagio->orientador?->usuario_id === $usuario->id)
            || ($usuario->temPerfil(UserRole::EMPRESA) && ($estagio->empresa?->user_id === $usuario->id
                || $estagio->supervisor?->usuario_id === $usuario->id));
    }

    public function submit(User $usuario, Estagio $estagio): bool
    {
        return $usuario->temPerfil(UserRole::DIRETOR) || ($usuario->temPerfil(UserRole::ALUNO) && $this->view($usuario, $estagio));
    }

    public function review(User $usuario, Estagio $estagio): bool
    {
        return $usuario->temPerfil(UserRole::DIRETOR) || ($usuario->temPerfil(UserRole::PROFESSOR) && $this->view($usuario, $estagio));
    }

    public function cancelarDesvioFuncao(User $usuario, Estagio $estagio): bool
    {
        return $this->review($usuario, $estagio);
    }

    public function sign(User $usuario, Estagio $estagio): bool
    {
        return $usuario->temPerfil(UserRole::EMPRESA) && $this->view($usuario, $estagio);
    }

    public function transition(User $usuario, Estagio $estagio): bool
    {
        return $usuario->temPerfil(UserRole::DIRETOR);
    }

    public function emitirCertidao(User $usuario, Estagio $estagio): bool
    {
        return $usuario->temPerfil(UserRole::DIRETOR, UserRole::ALUNO) && $this->view($usuario, $estagio);
    }

    public function obterTce(User $usuario, Estagio $estagio): bool
    {
        return $this->view($usuario, $estagio);
    }

    public function vincularOrientador(User $usuario, Estagio $estagio): bool
    {
        return $usuario->temPerfil(UserRole::DIRETOR);
    }
}
