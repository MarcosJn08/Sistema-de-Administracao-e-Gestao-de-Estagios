<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Documento;
use App\Models\User;

class AssinaturaPolicy
{
    public function view(User $user, Documento $documento): bool
    {
        if ($user->temPerfil(UserRole::DIRETOR)) {
            return true;
        }

        $estagio = $documento->estagio;
        if ($estagio) {
            if ($user->temPerfil(UserRole::ALUNO) && $estagio->aluno?->usuario_id === $user->id) {
                return true;
            }
            if ($user->temPerfil(UserRole::PROFESSOR) && $estagio->orientador?->usuario_id === $user->id) {
                return true;
            }
            if ($user->temPerfil(UserRole::EMPRESA) && ($estagio->empresa?->user_id === $user->id
                || $estagio->supervisor?->usuario_id === $user->id)) {
                return true;
            }
        }

        if ($documento->aluno && $documento->aluno->usuario_id === $user->id) {
            return true;
        }

        return false;
    }

    public function assinar(User $user, Documento $documento): bool
    {
        if ($user->temPerfil(UserRole::DIRETOR)) {
            return true;
        }

        $estagio = $documento->estagio;
        if ($estagio) {
            if ($user->temPerfil(UserRole::ALUNO) && $estagio->aluno?->usuario_id === $user->id) {
                return true;
            }
            if ($user->temPerfil(UserRole::PROFESSOR) && ($estagio->orientador?->usuario_id === $user->id || $user->temPerfil(UserRole::PROFESSOR))) {
                return true;
            }
            if ($user->temPerfil(UserRole::EMPRESA) && ($estagio->empresa?->user_id === $user->id
                || $estagio->supervisor?->usuario_id === $user->id)) {
                return true;
            }
        }

        if ($documento->aluno && $documento->aluno->usuario_id === $user->id && $user->temPerfil(UserRole::ALUNO)) {
            return true;
        }

        return false;
    }
}
