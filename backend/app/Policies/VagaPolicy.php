<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vaga;
use Illuminate\Auth\Access\Response;

class VagaPolicy
{
    public function create(User $user): bool
    {
        return $user->role === 'empresa' && $user->empresaConcedente !== null;
    }

    public function view(User $user, Vaga $vaga): Response
    {
        return $user->role === 'empresa' && $vaga->empresa->user_id === $user->id
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, Vaga $vaga): Response
    {
        return $this->view($user, $vaga);
    }
}
