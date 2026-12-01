<?php

namespace App\Policies;

use App\Enums\StatusEstagio;
use App\Enums\StatusCandidatura;
use App\Models\Aluno;
use App\Models\Candidatura;
use App\Models\Estagio;
use App\Models\User;
use App\Models\Vaga;
use App\Services\PerfilAlunoService;
use Illuminate\Auth\Access\Response;
use Illuminate\Validation\ValidationException;

class CandidaturaPolicy
{
    public function create(User $usuario, Vaga $vaga, ?Aluno $aluno): Response
    {
        if (! $vaga->estaPublicada()) {
            return Response::denyAsNotFound();
        }
        if ($usuario->role !== 'aluno' || ($aluno && $aluno->usuario_id !== $usuario->id)) {
            return Response::deny();
        }
        if (! $aluno?->turma) {
            throw ValidationException::withMessages(['vaga' => 'Sua conta não tem vínculo acadêmico. Procure o Núcleo de Estágio.']);
        }
        if ($aluno->turma->curso_id !== $vaga->curso_id) {
            throw ValidationException::withMessages(['vaga' => 'Você só pode se candidatar a vagas do seu curso.']);
        }
        if (Estagio::query()->where('aluno_id', $aluno->id)->where('status', StatusEstagio::EM_ANDAMENTO)->exists()) {
            throw ValidationException::withMessages(['vaga' => 'Você já está estagiando. Encerre ou conclua o estágio atual antes de se candidatar a outra vaga.']);
        }
        if (Candidatura::comAprovacaoVigente($aluno->id)->where('vaga_id', '!=', $vaga->id)->exists()) {
            throw ValidationException::withMessages(['vaga' => 'Você já foi aprovado em outra vaga de estágio.']);
        }
        $impedimento = app(PerfilAlunoService::class)->impedimentoCandidatura($aluno);
        if ($impedimento !== null) {
            throw ValidationException::withMessages(['vaga' => $impedimento]);
        }
        if ($vaga->candidaturas()->where('aluno_id', $aluno->id)->where('status', '!=', StatusCandidatura::RETIRADA)->exists()) {
            return Response::denyWithStatus(409);
        }

        return Response::allow();
    }

    public function triagem(User $usuario, Vaga $vaga): Response
    {
        return $usuario->role === 'empresa' && $vaga->empresa->user_id === $usuario->id
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function view(User $usuario, Candidatura $candidatura): Response
    {
        return $this->triagem($usuario, $candidatura->vaga);
    }

    public function update(User $usuario, Candidatura $candidatura): Response
    {
        return $this->view($usuario, $candidatura);
    }

    public function viewOwn(User $usuario, Candidatura $candidatura): Response
    {
        return $usuario->role === 'aluno' && $candidatura->aluno->usuario_id === $usuario->id
            ? Response::allow() : Response::denyAsNotFound();
    }
}
