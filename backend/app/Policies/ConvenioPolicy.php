<?php

namespace App\Policies;

use App\Models\Convenio;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ConvenioPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['empresa', 'diretor'], true);
    }

    public function view(User $user, Convenio $convenio): Response
    {
        return $user->role === 'diretor' || ($user->role === 'empresa' && $convenio->empresa->user_id === $user->id)
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, Convenio $convenio): bool
    {
        return $user->role === 'diretor';
    }
}
